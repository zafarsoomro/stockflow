<?php

namespace App\Controllers;

use CodeIgniter\HTTP\ResponseInterface;
use CodeIgniter\Database\BaseConnection;
use DomainException;
use Throwable;

// All stock mutations are conditional SQL statements, never read-modify-write.
final class Inventory extends BaseController
{
    private function run(callable $operation): ResponseInterface
    {
        $secret = (string) env('STOCKFLOW_TOKEN', '');
        if (strlen($secret) < 32) {
            return $this->reply(['error' => 'API token not configured'], 503);
        }

        $header = $this->request->getHeaderLine('Authorization');
        if (!str_starts_with($header, 'Bearer ') || !hash_equals($secret, substr($header, 7))) {
            return $this->response->setHeader('WWW-Authenticate', 'Bearer')
                ->setStatusCode(401)->setJSON(['error' => 'Invalid or missing bearer token']);
        }

        try {
            return $operation(db_connect());
        } catch (DomainException $e) {
            return $this->reply(['error' => $e->getMessage()], $e->getCode());
        } catch (Throwable $e) {
            log_message('error', 'StockFlow operation failed: {type}', ['type' => $e::class]);
            return $this->reply(['error' => 'Operation unavailable; retry safely'], 503);
        }
    }

    private function reply(array $body, int $status = 200): ResponseInterface
    {
        return $this->response->setStatusCode($status)->setJSON($body);
    }

    private function fail(string $message, int $code): never
    {
        throw new DomainException($message, $code);
    }

    private function body(): array
    {
        if (strlen($this->request->getBody()) > 16384) {
            $this->fail('Request body too large', 413);
        }
        try {
            $data = json_decode($this->request->getBody(), true, 16, JSON_THROW_ON_ERROR);
        } catch (\JsonException) {
            $this->fail('Expected a JSON object', 400);
        }
        if (!is_array($data) || array_is_list($data)) {
            $this->fail('Expected a JSON object', 400);
        }
        return $data;
    }

    private function integer(mixed $value, string $field, int $minimum, int $maximum): int
    {
        if (!is_int($value) || $value < $minimum || $value > $maximum) {
            $this->fail("$field must be an integer from $minimum to $maximum", 422);
        }
        return $value;
    }

    private function reference(mixed $value, string $field, int $length): string
    {
        if (!is_string($value) || strlen($value) > $length || !preg_match('/\A[A-Z0-9][A-Z0-9_-]*\z/D', $value)) {
            $this->fail("$field must use uppercase letters, digits, hyphens or underscores", 422);
        }
        return $value;
    }

    private function atomic(BaseConnection $db, callable $callback): mixed
    {
        if (!$db->transBegin()) {
            throw new \RuntimeException('Cannot start transaction');
        }
        try {
            $result = $callback();
            if (!$db->transStatus() || !$db->transCommit()) {
                throw new \RuntimeException('Transaction failed');
            }
            return $result;
        } catch (Throwable $error) {
            $db->transRollback();
            throw $error;
        }
    }

    private function normalize(array $row): array
    {
        foreach (['id', 'product_id', 'available', 'quantity'] as $key) {
            if (isset($row[$key])) {
                $row[$key] = (int) $row[$key];
            }
        }
        return $row;
    }

    public function products(): ResponseInterface
    {
        return $this->run(function (BaseConnection $db) {
            $rows = $db->table('products')->orderBy('id')->limit(100)->get()->getResultArray();
            return $this->reply(['data' => array_map($this->normalize(...), $rows)]);
        });
    }

    public function createProduct(): ResponseInterface
    {
        return $this->run(function (BaseConnection $db) {
            $data = $this->body();
            $sku = $this->reference($data['sku'] ?? null, 'sku', 40);
            $name = $data['name'] ?? null;
            if (!is_string($name) || trim($name) === '' || mb_strlen($name) > 120) {
                $this->fail('name is required (maximum 120 characters)', 422);
            }
            $available = $this->integer($data['available'] ?? null, 'available', 0, 1000000);
            $row = compact('sku', 'name', 'available');
            try {
                if (!$db->table('products')->insert($row)) {
                    throw new \RuntimeException('Insert failed');
                }
            } catch (Throwable $e) {
                if ($db->table('products')->where('sku', $sku)->countAllResults()) {
                    $this->fail('SKU already exists', 409);
                }
                throw $e;
            }
            return $this->reply(['data' => ['id' => (int) $db->insertID()] + $row], 201);
        });
    }

    public function reservations(): ResponseInterface
    {
        return $this->run(function (BaseConnection $db) {
            $rows = $db->table('reservations')->orderBy('id')->limit(100)->get()->getResultArray();
            return $this->reply(['data' => array_map($this->normalize(...), $rows)]);
        });
    }

    private function byReference(BaseConnection $db, string $reference): ?array
    {
        $row = $db->table('reservations')->where('reference', $reference)->get()->getRowArray();
        return $row ? $this->normalize($row) : null;
    }

    private function replay(array $existing, int $product, int $quantity): ResponseInterface
    {
        if ($existing['product_id'] !== $product || $existing['quantity'] !== $quantity) {
            $this->fail('Reference already used with different reservation details', 409);
        }
        return $this->reply(['data' => $existing, 'replayed' => true]);
    }

    public function reserve(): ResponseInterface
    {
        return $this->run(function (BaseConnection $db) {
            $data = $this->body();
            $ref = $this->reference($data['reference'] ?? null, 'reference', 64);
            $product = $this->integer($data['product_id'] ?? null, 'product_id', 1, 2147483647);
            $quantity = $this->integer($data['quantity'] ?? null, 'quantity', 1, 1000000);
            if ($existing = $this->byReference($db, $ref)) {
                return $this->replay($existing, $product, $quantity);
            }

            try {
                $created = $this->atomic($db, function () use ($db, $ref, $product, $quantity) {
                    if (!$db->query('UPDATE products SET available = available - ? WHERE id = ? AND available >= ?', [$quantity, $product, $quantity])) {
                        throw new \RuntimeException('Stock update failed');
                    }
                    if ($db->affectedRows() !== 1) {
                        $this->fail('Product not found or insufficient available stock', 409);
                    }
                    $row = ['reference' => $ref, 'product_id' => $product, 'quantity' => $quantity, 'status' => 'reserved'];
                    if (!$db->table('reservations')->insert($row)) {
                        throw new \RuntimeException('Reservation insert failed');
                    }
                    return ['id' => (int) $db->insertID()] + $row;
                });
            } catch (Throwable $e) {
                // If a concurrent request won the unique reference, rollback
                // has already undone this request's stock update.
                if ($existing = $this->byReference($db, $ref)) {
                    return $this->replay($existing, $product, $quantity);
                }
                throw $e;
            }
            return $this->reply(['data' => $created, 'replayed' => false], 201);
        });
    }

    private function transition(string $id, string $target): ResponseInterface
    {
        return $this->run(function (BaseConnection $db) use ($id, $target) {
            $result = $this->atomic($db, function () use ($db, $id, $target) {
                if (!$db->query("UPDATE reservations SET status = ? WHERE id = ? AND status = 'reserved'", [$target, $id])) {
                    throw new \RuntimeException('Reservation update failed');
                }
                $changed = $db->affectedRows() === 1;
                $row = $db->table('reservations')->where('id', $id)->get()->getRowArray();
                if (!$row) {
                    $this->fail('Reservation not found', 404);
                }
                if (!$changed && $row['status'] !== $target) {
                    $this->fail('Reservation already finalized', 409);
                }
                if ($changed && $target === 'cancelled') {
                    if (!$db->query('UPDATE products SET available = available + ? WHERE id = ?', [(int) $row['quantity'], (int) $row['product_id']]) || $db->affectedRows() !== 1) {
                        throw new \RuntimeException('Stock restoration failed');
                    }
                }
                return $this->normalize($row);
            });
            return $this->reply(['data' => $result]);
        });
    }

    public function cancel(string $id): ResponseInterface
    {
        return $this->transition($id, 'cancelled');
    }

    public function fulfill(string $id): ResponseInterface
    {
        return $this->transition($id, 'fulfilled');
    }
}

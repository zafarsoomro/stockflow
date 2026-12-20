"""Run against a disposable StockFlow database only (Python standard library)."""
import json
import os
import urllib.error
import urllib.request
import uuid

BASE = os.environ.get("STOCKFLOW_TEST_URL", "http://127.0.0.1:8094").rstrip("/")
TOKEN = os.environ["STOCKFLOW_TEST_TOKEN"]
PREFIX = uuid.uuid4().hex[:10].upper()
checks = 0


def call(method, path, expected, data=None, auth=TOKEN, raw=None):
    global checks
    headers = {"Accept": "application/json", "Content-Type": "application/json"}
    if auth is not None:
        headers["Authorization"] = "Bearer " + auth
    body = raw if raw is not None else (json.dumps(data).encode() if data is not None else None)
    request = urllib.request.Request(BASE + "/api/v1/" + path, data=body, headers=headers, method=method)
    try:
        response = urllib.request.urlopen(request, timeout=10)
    except urllib.error.HTTPError as e:
        response = e
    with response:
        actual = response.status
        payload = response.read().decode()
    assert actual == expected, f"{method} {path}: expected {expected}, got {actual}: {payload[:300]}"
    checks += 1
    return json.loads(payload)


def stock(product):
    return next(p["available"] for p in call("GET", "products", 200)["data"] if p["id"] == product)


def main():
    call("GET", "products", 401, auth=None)
    call("GET", "reservations", 401, auth="incorrect")
    call("POST", "products", 400, raw=b"{")
    product = {"sku": "SKU-" + PREFIX, "name": "Fictional pens", "available": 10}
    call("POST", "products", 422, dict(product, available=-1))
    product_id = call("POST", "products", 201, product)["data"]["id"]
    call("POST", "products", 409, product)
    order = {"reference": "ORDER-" + PREFIX, "product_id": product_id, "quantity": 3}
    call("POST", "reservations", 422, dict(order, quantity=0))
    call("POST", "reservations", 409, dict(order, quantity=11))
    assert stock(product_id) == 10
    reservation = call("POST", "reservations", 201, order)["data"]["id"]
    assert stock(product_id) == 7
    replay = call("POST", "reservations", 200, order)
    assert replay["replayed"] is True and replay["data"]["id"] == reservation
    call("POST", "reservations", 409, dict(order, quantity=2))
    assert stock(product_id) == 7
    call("POST", f"reservations/{reservation}/cancel", 200)
    assert stock(product_id) == 10
    call("POST", f"reservations/{reservation}/cancel", 200)
    assert stock(product_id) == 10
    call("POST", f"reservations/{reservation}/fulfill", 409)
    other = call("POST", "reservations", 201, dict(order, reference="NEXT-" + PREFIX, quantity=4))["data"]["id"]
    call("POST", f"reservations/{other}/fulfill", 200)
    call("POST", f"reservations/{other}/fulfill", 200)
    call("POST", f"reservations/{other}/cancel", 409)
    assert stock(product_id) == 6
    rows = call("GET", "reservations", 200)["data"]
    assert {row["status"] for row in rows if row["id"] in (reservation, other)} == {"fulfilled", "cancelled"}
    call("POST", "reservations/2147483647/cancel", 404)
    print(f"PASS: {checks} HTTP checks and inventory invariants")


if __name__ == "__main__":
    main()

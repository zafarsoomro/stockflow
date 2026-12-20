<!doctype html>
<html lang="en">
<head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>StockFlow — Inventory API</title>
<style>
*{box-sizing:border-box}body{margin:0;background:#071624;color:#dfeaf1;font:16px/1.6 system-ui,sans-serif}main{max-width:970px;margin:0 auto;padding:48px 24px}header{padding:36px 0}h1{font-size:clamp(3rem,8vw,5rem);line-height:1.05;margin:.3em 0;letter-spacing:-.055em}h2{font-size:1.25rem}p{color:#aac0ce}strong,code{color:#90eadc}.badge{border:1px solid #2c706f;border-radius:30px;padding:6px 14px;color:#90eadc}.cards{display:grid;grid-template-columns:repeat(auto-fit,minmax(220px,1fr));gap:16px}article,section{border:1px solid #27435a;background:#102438;border-radius:14px;padding:20px;margin:14px 0}code{overflow-wrap:anywhere}ul{padding-left:18px}li{margin:.5em 0}.muted{font-size:.86rem}footer{margin-top:30px;color:#9fb9c9}
</style></head>
<body><main>
<header><span class="badge">CodeIgniter 4 · REST API</span><h1>StockFlow.</h1><p>Inventory reservations that prevent stock from being reserved twice.</p></header>
<div class="cards">
<article><strong>01 · Reserve</strong><p>Subtract stock only if the full requested quantity is available.</p></article>
<article><strong>02 · Fulfill</strong><p>Complete a reservation without subtracting the same stock again.</p></article>
<article><strong>03 · Cancel</strong><p>Release the held quantity once, even if a request is retried.</p></article>
</div>
<section><h2>API endpoints</h2><ul>
<li><code>GET /api/v1/products</code> — available stock</li>
<li><code>POST /api/v1/products</code> — create a product</li>
<li><code>GET /api/v1/reservations</code> — reservation ledger</li>
<li><code>POST /api/v1/reservations</code> — reserve units</li>
<li><code>POST /api/v1/reservations/{id}/cancel</code> — restore inventory</li>
<li><code>POST /api/v1/reservations/{id}/fulfill</code> — complete reservation</li>
</ul><p class="muted">Protected endpoints require an Authorization: Bearer token, configured locally. This page is documentation, not an authenticated application dashboard.</p></section>
<footer>StockFlow · Developer portfolio project</footer>
</main></body></html>

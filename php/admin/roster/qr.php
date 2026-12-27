<?php
declare(strict_types=1);

require_once __DIR__ . '/_access.php';

roster_require_access();
$address = 'https://www.golibertychurch.com/church-info/';
?><!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<title>Church Info QR code · Liberty Church</title>
<meta name="robots" content="noindex">
<style>
body{font:16px/1.5 Arial,Helvetica,sans-serif;color:#112016;text-align:center;margin:32px}
h1{font-size:34px;margin:0 0 6px}
p{margin:6px 0}
img{width:min(80vw,420px);height:auto;margin:18px auto;display:block;image-rendering:pixelated}
.url{font-weight:700;font-size:20px}
.bar{margin-bottom:20px}
.bar button,.bar a{font:inherit;padding:8px 14px;border:1px solid #1f8a4c;background:#1f8a4c;color:#fff;border-radius:0;cursor:pointer;text-decoration:none}
.bar a{background:#fff;color:#16643a}
@media print{.bar{display:none}}
</style>
</head>
<body>
<div class="bar"><button type="button" onclick="window.print()">Print</button> <a href="/assets/church-info-qr.png" download>Download picture</a> <a href="/php/admin/roster/index.php">Back to roster</a></div>
<h1>Update your Church Info</h1>
<p>Scan with your phone camera, fill in your household, and press Send.</p>
<img src="/assets/church-info-qr.png" alt="QR code that opens the Church Info page">
<p class="url">golibertychurch.com/church-info</p>
</body>
</html>

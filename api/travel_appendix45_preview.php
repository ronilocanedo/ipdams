<?php
// Data-free same-origin Appendix 45 print shell. All travel data and access checks
// remain in the existing authenticated APIs; no document ID or data in the URL.
declare(strict_types=1);
header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store, max-age=0, must-revalidate');
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('Referrer-Policy: no-referrer');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; script-src 'none'; font-src 'self'; img-src 'self' data:; object-src 'none'; base-uri 'none'; form-action 'none'; frame-ancestors 'none'");
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title>Appendix 45 · Itinerary of Travel</title><link rel="stylesheet" data-ipdams-appendix45-print href="../assets/travel-appendix45-print.css?v=20261204-3"></head><body data-ipdams-appendix45-preview><p>Preparing Appendix 45…</p></body></html>

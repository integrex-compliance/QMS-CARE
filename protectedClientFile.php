<?php
require_once __DIR__ . '/include/client_visibility.php';
session_start(['read_and_close' => true]);
header('Cache-Control: private, no-store');
if (!canViewQualityCouncil()) { http_response_code(404); exit; }

$urlPath = rawurldecode(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH));
if (!preg_match('~/uploads/(customers|contracts)/0*1456/(.+)$~iD', $urlPath, $match)) {
    http_response_code(404);
    exit;
}
$root = realpath(__DIR__ . '/uploads/' . strtolower($match[1]) . '/' . QCI_CUSTOMER_ID);
$file = $root ? realpath($root . DIRECTORY_SEPARATOR . $match[2]) : false;
if (!$file || strpos($file, $root . DIRECTORY_SEPARATOR) !== 0 || !is_file($file)) {
    http_response_code(404);
    exit;
}
$types = ['pdf' => 'application/pdf', 'png' => 'image/png', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg'];
$mime = $types[strtolower(pathinfo($file, PATHINFO_EXTENSION))] ?? 'application/octet-stream';
header('Content-Type: ' . $mime);
header('X-Content-Type-Options: nosniff');
header("Content-Disposition: " . ($mime === 'application/octet-stream' ? 'attachment' : 'inline')
    . "; filename*=UTF-8''" . rawurlencode(basename($file)));
readfile($file);

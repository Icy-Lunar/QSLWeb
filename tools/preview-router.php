<?php
declare(strict_types=1);

$root = realpath(dirname(__DIR__));
$requestPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
$requestPath = str_replace('\\', '/', rawurldecode($requestPath));

$isSensitive = str_contains($requestPath, "\0")
    || preg_match('#(?:^|/)\.#', $requestPath)
    || preg_match('#^/(?:app|config|database|docker|storage|tools)(?:/|$)#i', $requestPath)
    || preg_match('#\.(?:bak|conf|dist|example|ini|log|md|sql|ya?ml)$#i', $requestPath);

if ($root === false || $isSensitive) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not found';
    return true;
}

$target = realpath($root . DIRECTORY_SEPARATOR . ltrim($requestPath, '/'));
$normalizedRoot = strtolower($root);
$normalizedTarget = $target === false ? '' : strtolower($target);
if ($target !== false && $normalizedTarget !== $normalizedRoot && !str_starts_with($normalizedTarget, $normalizedRoot . DIRECTORY_SEPARATOR)) {
    http_response_code(404);
    header('Content-Type: text/plain; charset=utf-8');
    echo 'Not found';
    return true;
}

return false;

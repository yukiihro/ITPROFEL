<?php
function customerIdentityDocumentPath(string $storedPath): ?string
{
    if (!preg_match('#^id-documents/[a-f0-9]{64}\.(?:jpg|png|webp)$#D', $storedPath)) {
        return null;
    }

    $filename = substr($storedPath, strlen('id-documents/'));
    $path = dirname(__DIR__, 3)
        . DIRECTORY_SEPARATOR . 'Customer-System'
        . DIRECTORY_SEPARATOR . 'storage'
        . DIRECTORY_SEPARATOR . 'id-documents'
        . DIRECTORY_SEPARATOR . $filename;

    return is_file($path) ? $path : null;
}

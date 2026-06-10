<?php

declare(strict_types=1);

if (! isset($_FILES['file']) || $_FILES['file']['error'] !== UPLOAD_ERR_OK) {
    http_response_code(422);
    echo json_encode(['ok' => false, 'error' => 'missing file']);

    return;
}

http_response_code(201);
header('Content-Type: application/json');
echo json_encode([
    'ok' => true,
    'filename' => $_FILES['file']['name'],
    'size' => $_FILES['file']['size'],
    'file_timestamp' => $_POST['file_timestamp'] ?? null,
]);

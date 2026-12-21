<?php
declare(strict_types=1);

/** POST /visit — page views and shopping steps for Admin → Website traffic. See includes/Traffic.php. */
function visit_collect(): array
{
    [$status, $data] = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0) > Traffic::MAX_BYTES
        ? [413, null]
        : Traffic::collect((string) file_get_contents('php://input', false, null, 0, Traffic::MAX_BYTES + 1));
    if ($data !== null) {
        return $data;
    }
    if ($status >= 400) {
        throw new ApiError('Not recorded.', $status);
    }
    http_response_code($status);
    exit;
}

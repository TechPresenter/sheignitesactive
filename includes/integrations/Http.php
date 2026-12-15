<?php
declare(strict_types=1);

/**
 * Tiny JSON HTTP client shared by every integration (payments, Shiprocket, Snapkio, OpenAI).
 * Uses ext-curl when the web server has it and falls back to PHP HTTPS streams (ext-openssl) when it does not,
 * so the integrations work on hosts where curl is not loaded under Apache.
 */
final class Http
{
    /** @return array{status:int,data:array,raw:string,headers:array} */
    public static function request(string $method, string $url, array $headers = [], ?array $json = null, int $timeout = 30, ?string $basicAuth = null): array
    {
        $url = self::remap($url);
        $hdr = array_merge(['Accept: application/json', 'User-Agent: SheIgnites-Store/1.0'], $headers);
        $body = null;
        if ($json !== null) {
            $hdr[] = 'Content-Type: application/json';
            $body = json_encode($json, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }
        if ($basicAuth !== null) {
            $hdr[] = 'Authorization: Basic ' . base64_encode($basicAuth);
        }
        [$status, $raw, $respHeaders] = function_exists('curl_init')
            ? self::viaCurl($method, $url, $hdr, $body, $timeout)
            : self::viaStream($method, $url, $hdr, $body, $timeout);
        $data = json_decode($raw, true);
        return ['status' => $status, 'data' => is_array($data) ? $data : [], 'raw' => $raw, 'headers' => $respHeaders];
    }

    private static function viaCurl(string $method, string $url, array $hdr, ?string $body, int $timeout): array
    {
        $ch = curl_init($url);
        $respHeaders = [];
        curl_setopt_array($ch, [
            CURLOPT_CUSTOMREQUEST  => $method,
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER     => $hdr,
            CURLOPT_TIMEOUT        => $timeout,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_SSL_VERIFYPEER => true,
            CURLOPT_HEADERFUNCTION => function ($ch, $line) use (&$respHeaders) {
                $parts = explode(':', $line, 2);
                if (count($parts) === 2) {
                    $respHeaders[strtolower(trim($parts[0]))] = trim($parts[1]);
                }
                return strlen($line);
            },
        ]);
        if ($body !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, $body);
        }
        $raw = curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        if ($raw === false) {
            throw new RuntimeException('Connection failed: ' . $err);
        }
        return [$code, (string) $raw, $respHeaders];
    }

    private static function viaStream(string $method, string $url, array $hdr, ?string $body, int $timeout): array
    {
        if (str_starts_with($url, 'https://') && !extension_loaded('openssl')) {
            throw new RuntimeException('This server cannot make HTTPS requests: enable the curl or openssl PHP extension.');
        }
        $ctx = stream_context_create([
            'http' => [
                'method' => $method, 'header' => implode("\r\n", $hdr), 'content' => $body ?? '',
                'timeout' => $timeout, 'ignore_errors' => true, 'protocol_version' => 1.1,
            ],
            'ssl' => ['verify_peer' => true, 'verify_peer_name' => true],
        ]);
        $raw = @file_get_contents($url, false, $ctx);
        if ($raw === false) {
            $err = error_get_last();
            throw new RuntimeException('Connection failed: ' . ($err['message'] ?? 'network error'));
        }
        $status = 0;
        $respHeaders = [];
        // $http_response_header is populated by the http wrapper in this scope
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $m)) {
                $status = (int) $m[1];
            } elseif (str_contains($line, ':')) {
                [$k, $v] = explode(':', $line, 2);
                $respHeaders[strtolower(trim($k))] = trim($v);
            }
        }
        return [$status, (string) $raw, $respHeaders];
    }
    /**
     * Test harness only (tools/integration-test.php): while storage/test-endpoints.json exists on a LOCAL install,
     * provider URLs are pointed at a mock server on 127.0.0.1. Ignored completely when app.env is not "local".
     */
    private static function remap(string $url): string
    {
        static $map = null;
        if ($map === null) {
            $map = [];
            $file = SI_ROOT . '/storage/test-endpoints.json';
            if (cfg('app.env') === 'local' && is_file($file)) {
                $map = array_filter((array) json_decode((string) file_get_contents($file), true), fn($to) => is_string($to) && str_starts_with($to, 'http://127.0.0.1:'));
            }
        }
        foreach ($map as $from => $to) {
            if (str_starts_with($url, (string) $from)) {
                return $to . substr($url, strlen((string) $from));
            }
        }
        return $url;
    }
}

<?php

declare(strict_types=1);

namespace Mizanpage\Http;

use Mizanpage\Exception\MizanpageException;

/**
 * Sends requests with ext-curl, nothing else needed.
 */
final class CurlTransport implements Transport
{
    public function send(string $method, string $url, array $headers, ?string $body, int $timeout): Response
    {
        if ($method === '') {
            throw new MizanpageException(0, 'network_error', 'No HTTP method.');
        }

        $handle = curl_init($url);

        if ($handle === false) {
            throw new MizanpageException(0, 'network_error', 'cURL could not be initialised.');
        }

        $lines = [];

        foreach ($headers as $name => $value) {
            $lines[] = $name . ': ' . $value;
        }

        $received = [];
        curl_setopt_array($handle, [
            \CURLOPT_CUSTOMREQUEST => $method,
            \CURLOPT_HTTPHEADER => $lines,
            \CURLOPT_RETURNTRANSFER => true,
            \CURLOPT_TIMEOUT => $timeout,
            \CURLOPT_CONNECTTIMEOUT => min(10, $timeout),
            \CURLOPT_FOLLOWLOCATION => false,
            \CURLOPT_HEADERFUNCTION => static function (\CurlHandle $curl, string $line) use (&$received): int {
                $parts = explode(':', $line, 2);

                if (\count($parts) === 2) {
                    $received[strtolower(trim($parts[0]))] = trim($parts[1]);
                }

                return \strlen($line);
            },
        ]);

        if ($body !== null) {
            curl_setopt($handle, \CURLOPT_POSTFIELDS, $body);
        }

        $content = curl_exec($handle);

        if ($content === false || ! \is_string($content)) {
            $message = curl_error($handle);

            throw new MizanpageException(0, 'network_error', $message === '' ? 'The request failed.' : $message);
        }

        $status = (int) curl_getinfo($handle, \CURLINFO_RESPONSE_CODE);

        /** @var array<string, string> $received */
        return new Response($status, $received, $content);
    }
}

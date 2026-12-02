<?php

declare(strict_types=1);

namespace Mizanpage\Tests;

use Mizanpage\Client;
use Mizanpage\Exception\MizanpageException;
use Mizanpage\Exception\WebhookVerificationException;
use Mizanpage\Http\Response;
use Mizanpage\Webhook;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    public function testRenderSendsTheKeyTheBodyAndTheOptionsAndReturnsThePdf(): void
    {
        $transport = new FakeTransport([new Response(200, [
            'content-type' => 'application/pdf',
            'x-mizanpage-generation' => 'gen-1',
            'x-mizanpage-template' => 'tpl-1;version=4',
        ], '%PDF')]);
        $client = new Client('mzp_live_x', ['base_url' => 'https://api.test/', 'organisation' => 'org-42', 'user_id' => 'u1', 'user_name' => 'Ana', 'transport' => $transport]);

        $pdf = $client->render(['template' => 'facture', 'data' => ['values' => ['client.nom' => 'Jean']]], 'k-1');

        self::assertSame('https://api.test/v1/render', $transport->sent[0]['url']);
        self::assertSame('POST', $transport->sent[0]['method']);
        self::assertSame('Bearer mzp_live_x', $transport->sent[0]['headers']['Authorization']);
        self::assertSame('k-1', $transport->sent[0]['headers']['Idempotency-Key']);
        self::assertSame('org-42', $transport->sent[0]['headers']['X-Mizanpage-Organisation']);
        self::assertSame('Ana', $transport->sent[0]['headers']['X-Mizanpage-User-Name']);
        self::assertSame(['format' => 'pdf', 'template' => 'facture', 'data' => ['values' => ['client.nom' => 'Jean']]], json_decode((string) $transport->sent[0]['body'], true));
        self::assertSame('%PDF', $pdf->pdf);
        self::assertSame('gen-1', $pdf->generationId);
        self::assertSame('tpl-1', $pdf->templateId);
        self::assertSame(4, $pdf->templateVersion);
        self::assertFalse($pdf->test);
    }

    public function testAnApiErrorBecomesAnExceptionWithItsCodeAndDetails(): void
    {
        $client = new Client('k', ['transport' => new FakeTransport([FakeTransport::json(409, ['error' => ['code' => 'not_published', 'message' => 'Pas publié.', 'details' => ['template' => 'x']]])])]);

        try {
            $client->render(['template' => 'x']);
            self::fail('No exception.');
        } catch (MizanpageException $exception) {
            self::assertSame(409, $exception->status);
            self::assertSame('not_published', $exception->errorCode);
            self::assertSame('Pas publié.', $exception->getMessage());
            self::assertSame(['template' => 'x'], $exception->details);
        }
    }

    public function testCreateAndWaitQueuesPollsAndDownloads(): void
    {
        $transport = new FakeTransport([
            FakeTransport::json(202, ['id' => 'r1', 'status' => 'queued']),
            FakeTransport::json(200, ['id' => 'r1', 'status' => 'succeeded']),
            new Response(200, ['content-type' => 'application/pdf'], '%PDF'),
        ]);
        $client = new Client('k', ['base_url' => 'https://api.test', 'transport' => $transport]);

        $result = $client->renders()->createAndWait(['template' => 'facture', 'reference' => 'Ligne 2']);

        self::assertSame('succeeded', $result['render']['status']);
        self::assertSame('%PDF', $result['pdf']);
        self::assertSame(['https://api.test/v1/renders', 'https://api.test/v1/renders/r1', 'https://api.test/v1/renders/r1/pdf'], array_column($transport->sent, 'url'));
        self::assertSame('Ligne 2', json_decode((string) $transport->sent[0]['body'], true)['reference']);
    }

    public function testWaitThrowsTheRenderError(): void
    {
        $client = new Client('k', ['transport' => new FakeTransport([FakeTransport::json(200, ['id' => 'r1', 'status' => 'failed', 'error' => ['code' => 'template_archived', 'message' => 'Retiré.']])])]);

        $this->expectException(MizanpageException::class);
        $this->expectExceptionMessage('Retiré.');
        $client->renders()->wait('r1');
    }

    public function testTemplatesAreListedByKind(): void
    {
        $transport = new FakeTransport([FakeTransport::json(200, ['data' => [['id' => 't1', 'kind' => 'invoice']]])]);
        $client = new Client('k', ['base_url' => 'https://api.test', 'transport' => $transport]);

        self::assertSame('t1', $client->templates()->list('invoice')[0]['id']);
        self::assertSame('https://api.test/v1/templates?kind=invoice', $transport->sent[0]['url']);
    }

    public function testAWebhookIsVerifiedAndAnythingElseRefused(): void
    {
        $key = '0123456789abcdef0123456789abcdef';
        $secret = 'whsec_' . base64_encode($key);
        $body = (string) json_encode(['id' => 'evt_1', 'type' => 'render.completed']);
        $timestamp = (string) time();
        $headers = [
            'Webhook-Id' => 'msg_1',
            'Webhook-Timestamp' => $timestamp,
            'Webhook-Signature' => 'v1,' . base64_encode(hash_hmac('sha256', 'msg_1.' . $timestamp . '.' . $body, $key, true)),
        ];

        self::assertSame('render.completed', Webhook::verify($body, $headers, $secret)['type']);

        foreach ([[$body . ' ', $headers], [$body, ['Webhook-Timestamp' => (string) (time() - 3600)] + $headers], [$body, ['Webhook-Signature' => 'v1,abc'] + $headers]] as [$payload, $sent]) {
            try {
                Webhook::verify($payload, $sent, $secret);
                self::fail('Accepted.');
            } catch (WebhookVerificationException) {
                self::addToAssertionCount(1);
            }
        }
    }

    public function testPdfToolsSendTheirBodies(): void
    {
        $transport = new FakeTransport([
            new Response(200, ['content-type' => 'application/pdf', 'x-mizanpage-generation' => 'gen-2', 'x-mizanpage-test' => '1'], '%PDF'),
            new Response(200, ['content-type' => 'application/pdf'], '%PDF'),
            new Response(200, ['content-type' => 'application/zip'], 'PK'),
        ]);
        $client = new Client('k', ['base_url' => 'https://api.test', 'transport' => $transport]);

        $html = $client->pdf()->fromHtml('<h1>Bon</h1>', ['paper' => 'A5', 'margins' => 15], 'h-1');
        $client->pdf()->merge(["\x01\x02", "\xff"]);
        $zip = $client->pdf()->split("\x01\x02\x03", ['every' => 1]);

        self::assertSame('https://api.test/v1/pdf/html', $transport->sent[0]['url']);
        self::assertSame('h-1', $transport->sent[0]['headers']['Idempotency-Key']);
        self::assertSame(['paper' => 'A5', 'margins' => 15, 'html' => '<h1>Bon</h1>'], json_decode((string) $transport->sent[0]['body'], true));
        self::assertSame('gen-2', $html->generationId);
        self::assertTrue($html->test);
        self::assertSame('https://api.test/v1/pdf/merge', $transport->sent[1]['url']);
        self::assertSame(['pdfs' => ['AQI=', '/w==']], json_decode((string) $transport->sent[1]['body'], true));
        self::assertSame(['every' => 1, 'pdf' => 'AQID'], json_decode((string) $transport->sent[2]['body'], true));
        self::assertSame('PK', $zip);
    }
}

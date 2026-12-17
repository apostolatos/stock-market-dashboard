<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class QuotesTest extends WebTestCase
{
    public function testRequiresCsrfToken(): void
    {
        $client = static::createClient([], ['REMOTE_ADDR' => sprintf('2001:db8:%x:%x::1', random_int(0, 65535), random_int(0, 65535))]);
        $client->request('POST', '/api/quotes', server: ['CONTENT_TYPE' => 'application/json'], content: '{}');
        self::assertResponseStatusCodeSame(403);
    }

    public function testRejectsInvalidInput(): void
    {
        $client = static::createClient([], ['REMOTE_ADDR' => sprintf('2001:db8:%x:%x::1', random_int(0, 65535), random_int(0, 65535))]);
        $crawler = $client->request('GET', '/');
        self::assertResponseIsSuccessful();
        $token = $crawler->filter('#root')->attr('data-csrf-token');
        $client->request('POST', '/api/quotes', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $token,
        ], content: json_encode(['symbol' => '!', 'startDate' => '2025-02-31', 'endDate' => '2025-01-01', 'email' => 'wrong']));
        self::assertResponseStatusCodeSame(422);
        $response = json_decode($client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertArrayHasKey('symbol', $response['errors']);
        self::assertArrayHasKey('startDate', $response['errors']);
        self::assertArrayHasKey('email', $response['errors']);
    }

    public function testValidRequestReturnsProviderData(): void
    {
        $client = static::createClient([], ['REMOTE_ADDR' => sprintf('2001:db8:%x:%x::1', random_int(0, 65535), random_int(0, 65535))]);
        $client->disableReboot();
        $container = static::getContainer();
        $em = $container->get(\Doctrine\ORM\EntityManagerInterface::class);
        self::assertSame('prices_test', $em->getConnection()->getDatabase());
        $existing = $em->getRepository(\App\Entity\Symbol::class)->findOneBy(['symbol' => 'AAPL']);
        $symbol = $existing ?? (new \App\Entity\Symbol())->setSymbol('AAPL')->setName('Apple')->setMarket('Q');
        if (!$existing) {
            $em->persist($symbol);
            $em->flush();
        }
        try {
            $body = json_encode(['Time Series (Daily)' => [
                '2025-01-02' => ['1. open' => '1', '2. high' => '2', '3. low' => '0.5', '4. close' => '1.5', '5. volume' => '10'],
            ]], JSON_THROW_ON_ERROR);
            $mock = new \Symfony\Component\HttpClient\MockHttpClient(new \Symfony\Component\HttpClient\Response\MockResponse($body));
            $container->set(\App\Service\MarketData::class, new \App\Service\MarketData($mock, 'test-key'));
            $crawler = $client->request('GET', '/');
            $client->request('POST', '/api/quotes', server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_CSRF_TOKEN' => $crawler->filter('#root')->attr('data-csrf-token'),
            ], content: json_encode(['symbol' => 'AAPL', 'startDate' => '2025-01-01', 'endDate' => '2025-01-03', 'email' => 'test@example.com']));
            self::assertResponseIsSuccessful();
            $response = json_decode($client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame('2025-01-02', $response['quotes'][0]['date']);
            self::assertSame(1.5, $response['quotes'][0]['close']);
        } finally {
            if (!$existing) {
                $em->getConnection()->delete('symbol', ['id' => $symbol->getId()]);
            }
        }
    }

    public function testDemoReturnsSampleWithoutSendingEmail(): void
    {
        $client = static::createClient([], ['REMOTE_ADDR' => sprintf('2001:db8:%x:%x::1', random_int(0, 65535), random_int(0, 65535))]);
        $client->disableReboot();
        $container = static::getContainer();
        $http = new \Symfony\Component\HttpClient\MockHttpClient(static function (): never {
            throw new \RuntimeException('Demo must not call the provider.');
        });
        $container->set(\App\Service\MarketData::class, new \App\Service\MarketData($http, '', \App\Service\MarketData::MODE_DEMO));
        $mailer = $this->createMock(\Symfony\Component\Mailer\MailerInterface::class);
        $mailer->expects(self::never())->method('send');
        $container->set(\App\Service\QuoteNotifier::class, new \App\Service\QuoteNotifier($mailer, 'local@example.test'));

        $crawler = $client->request('GET', '/');
        self::assertSame('true', $crawler->filter('#root')->attr('data-demo'));
        $client->request('POST', '/api/quotes', server: [
            'CONTENT_TYPE' => 'application/json',
            'HTTP_X_CSRF_TOKEN' => $crawler->filter('#root')->attr('data-csrf-token'),
        ], content: json_encode(['symbol' => 'aapl', 'startDate' => '2025-01-02', 'endDate' => '2025-01-06']));
        self::assertResponseIsSuccessful();
        $response = json_decode($client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
        self::assertSame('demo', $response['mode']);
        self::assertCount(3, $response['quotes']);
        self::assertSame([
            'date' => '2025-01-02',
            'open' => 100,
            'high' => 104,
            'low' => 99,
            'close' => 103,
            'volume' => 1200000,
        ], $response['quotes'][0]);
    }

    public function testRateLimitRejectsRepeatedRequests(): void
    {
        $client = static::createClient([], ['REMOTE_ADDR' => sprintf('2001:db8:%x:%x::1', random_int(0, 65535), random_int(0, 65535))]);
        $client->disableReboot();

        for ($i = 0; $i < 5; $i++) {
            $client->request('POST', '/api/quotes', server: ['CONTENT_TYPE' => 'application/json'], content: '{}');
            self::assertResponseStatusCodeSame(403);
        }
        $client->request('POST', '/api/quotes', server: ['CONTENT_TYPE' => 'application/json'], content: '{}');
        self::assertResponseStatusCodeSame(429);
    }

    public function testMailerFailureReturnsAnError(): void
    {
        $client = static::createClient([], ['REMOTE_ADDR' => sprintf('2001:db8:%x:%x::1', random_int(0, 65535), random_int(0, 65535))]);
        $client->disableReboot();
        $container = static::getContainer();
        $em = $container->get(\Doctrine\ORM\EntityManagerInterface::class);
        self::assertSame('prices_test', $em->getConnection()->getDatabase());
        $existing = $em->getRepository(\App\Entity\Symbol::class)->findOneBy(['symbol' => 'AAPL']);
        $symbol = $existing ?? (new \App\Entity\Symbol())->setSymbol('AAPL')->setName('Apple')->setMarket('Q');
        if (!$existing) {
            $em->persist($symbol);
            $em->flush();
        }

        try {
            $body = '{"Time Series (Daily)":{"2025-01-02":{"1. open":"1","2. high":"2","3. low":"1","4. close":"2","5. volume":"10"}}}';
            $http = new \Symfony\Component\HttpClient\MockHttpClient(new \Symfony\Component\HttpClient\Response\MockResponse($body));
            $container->set(\App\Service\MarketData::class, new \App\Service\MarketData($http, 'test-key'));
            $mailer = $this->createMock(\Symfony\Component\Mailer\MailerInterface::class);
            $mailer->expects(self::once())->method('send')->willThrowException(new \Symfony\Component\Mailer\Exception\TransportException('failed'));
            $container->set(\App\Service\QuoteNotifier::class, new \App\Service\QuoteNotifier($mailer, 'local@example.test'));
            $crawler = $client->request('GET', '/');
            $client->request('POST', '/api/quotes', server: [
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X_CSRF_TOKEN' => $crawler->filter('#root')->attr('data-csrf-token'),
            ], content: json_encode(['symbol' => 'AAPL', 'startDate' => '2025-01-01', 'endDate' => '2025-01-03', 'email' => 'test@example.com']));
            self::assertResponseStatusCodeSame(503);
            $response = json_decode($client->getResponse()->getContent(), true, 512, JSON_THROW_ON_ERROR);
            self::assertSame('Prices were retrieved, but the email could not be sent.', $response['error']);
        } finally {
            if (!$existing) {
                $em->getConnection()->delete('symbol', ['id' => $symbol->getId()]);
            }
        }
    }
}

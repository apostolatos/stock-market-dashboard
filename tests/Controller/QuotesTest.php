<?php

namespace App\Tests\Controller;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class QuotesTest extends WebTestCase
{
    public function testRequiresCsrfToken(): void
    {
        $client = static::createClient();
        $client->request('POST', '/api/quotes', server: ['CONTENT_TYPE' => 'application/json'], content: '{}');
        self::assertResponseStatusCodeSame(403);
    }

    public function testRejectsInvalidInput(): void
    {
        $client = static::createClient();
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
        $client = static::createClient();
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
                $em->remove($symbol);
                $em->flush();
            }
        }
    }
}

<?php

declare(strict_types=1);

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

uses(WebTestCase::class);

it('shows the public About page with a link back to the latest playlist', function (): void {
    $browser = self::createClient();
    $page = $browser->request('GET', '/about');
    self::assertResponseIsSuccessful();

    expect($page->filter('#about-title')->text())->toBe('About Black Christmas')
        ->and($page->filter('#about-placeholder')->count())->toBe(1)
        ->and($page->filter('meta[name="color-scheme"]')->attr('content'))->toBe('dark')
        ->and($page->filter('#about-home')->attr('href'))->toBe('/');
});

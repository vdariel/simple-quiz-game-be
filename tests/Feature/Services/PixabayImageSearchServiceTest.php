<?php

use App\Enums\PixabayCategory;
use App\Enums\PixabayImageType;
use App\Services\PixabayImageSearchService;
use Illuminate\Http\Client\Request;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;

it('returns safe image results with Pixabay attribution', function () {
    Cache::flush();
    config([
        'services.pixabay.key' => 'pixabay-test-key',
        'services.pixabay.url' => 'https://pixabay.com/api',
        'services.pixabay.language' => 'en',
    ]);
    Http::preventStrayRequests();
    Http::fake([
        'pixabay.com/api*' => Http::response([
            'total' => 12,
            'totalHits' => 1,
            'hits' => [
                [
                    'id' => 195893,
                    'pageURL' => 'https://pixabay.com/photos/flower-195893/',
                    'webformatURL' => 'https://cdn.pixabay.com/photo/flower_640.jpg',
                ],
            ],
        ]),
    ]);

    $results = app(PixabayImageSearchService::class)->search(
        query: 'yellow flowers',
        page: 2,
        imageType: PixabayImageType::Photo,
        category: PixabayCategory::Nature,
    );

    expect($results)->toBe([
        'total' => 12,
        'totalHits' => 1,
        'hits' => [
            [
                'id' => 195893,
                'pageURL' => 'https://pixabay.com/photos/flower-195893/',
                'webformatURL' => 'https://cdn.pixabay.com/photo/flower_640.jpg',
            ],
        ],
        'attribution' => [
            'name' => 'Pixabay',
            'url' => 'https://pixabay.com/',
        ],
    ]);
    Http::assertSent(fn (Request $request): bool => $request->method() === 'GET'
        && str_starts_with($request->url(), 'https://pixabay.com/api/?')
        && $request['key'] === 'pixabay-test-key'
        && $request['q'] === 'yellow flowers'
        && $request['lang'] === 'en'
        && $request['image_type'] === 'photo'
        && $request['category'] === 'nature'
        && $request['safesearch'] === 'true'
        && $request['page'] === 2
        && $request['per_page'] === 5
        && $request['min_width'] === 500
        && $request['min_height'] === 500);
});

it('caches identical searches for 24 hours', function () {
    Cache::flush();
    config([
        'services.pixabay.key' => 'pixabay-test-key',
        'services.pixabay.url' => 'https://pixabay.com/api',
    ]);
    Http::preventStrayRequests();
    Http::fake([
        'pixabay.com/api*' => Http::response([
            'total' => 0,
            'totalHits' => 0,
            'hits' => [],
        ]),
    ]);
    $service = app(PixabayImageSearchService::class);

    $service->search('mountains');
    $this->travel(23)->hours();
    $service->search('mountains');
    Http::assertSentCount(1);
    $this->travel(2)->hours();
    $service->search('mountains');

    Http::assertSentCount(2);
});

it('rejects parameters outside the Pixabay search limits', function (
    string $query,
    int $page,
) {
    Http::preventStrayRequests();

    expect(fn () => app(PixabayImageSearchService::class)->search(
        $query,
        $page,
    ))->toThrow(InvalidArgumentException::class);
    Http::assertNothingSent();
})->with([
    'query longer than 100 characters' => [str_repeat('a', 101), 1],
    'page lower than one' => ['mountains', 0],
]);

it('rejects negative minimum image dimensions', function (int $minWidth, int $minHeight) {
    Http::preventStrayRequests();

    expect(fn () => app(PixabayImageSearchService::class)->search(
        query: 'mountains',
        minWidth: $minWidth,
        minHeight: $minHeight,
    ))->toThrow(InvalidArgumentException::class);
    Http::assertNothingSent();
})->with([
    'negative minimum width' => [-1, 500],
    'negative minimum height' => [500, -1],
]);

it('throws when Pixabay returns an error response', function () {
    Cache::flush();
    config([
        'services.pixabay.key' => 'pixabay-test-key',
        'services.pixabay.url' => 'https://pixabay.com/api',
    ]);
    Http::preventStrayRequests();
    Http::fake([
        'pixabay.com/api*' => Http::response('API rate limit exceeded', 429),
    ]);

    expect(fn () => app(PixabayImageSearchService::class)->search('mountains'))
        ->toThrow(RequestException::class);
});

<?php

namespace App\Services;

use App\Enums\PixabayCategory;
use App\Enums\PixabayImageType;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use InvalidArgumentException;
use JsonException;
use LogicException;
use Throwable;
use UnexpectedValueException;

final class PixabayImageSearchService
{
    private const int RESULTS_PER_PAGE = 5;

    /**
     * @return array{
     *     total: int,
     *     totalHits: int,
     *     hits: list<array<string, mixed>>,
     *     attribution: array{name: string, url: string}
     * }
     *
     * @throws JsonException
     */
    public function search(
        string $query,
        int $page = 1,
        PixabayImageType $imageType = PixabayImageType::All,
        ?PixabayCategory $category = null,
        int $minWidth = 500,
        int $minHeight = 500,
    ): array {
        $query = trim($query);

        $this->validateSearchParameters(
            $query,
            $page,
            $minWidth,
            $minHeight,
        );

        $apiKey = config('services.pixabay.key');

        if (! is_string($apiKey) || $apiKey === '') {
            throw new LogicException('The Pixabay API key is not configured.');
        }

        $parameters = [
            'q' => $query,
            'lang' => config('services.pixabay.language', 'en'),
            'image_type' => $imageType->value,
            'safesearch' => 'true',
            'page' => $page,
            'per_page' => self::RESULTS_PER_PAGE,
            'min_width' => $minWidth,
            'min_height' => $minHeight,
        ];

        if ($category !== null) {
            $parameters['category'] = $category->value;
        }

        $cacheKey = 'pixabay:images:'.hash(
            'sha256',
            json_encode($parameters, JSON_THROW_ON_ERROR),
        );

        return Cache::remember(
            $cacheKey,
            now()->addDay(),
            fn (): array => $this->requestImages($apiKey, $parameters),
        );
    }

    /**
     * @param array{
     *     q: string,
     *     lang: mixed,
     *     image_type: string,
     *     safesearch: string,
     *     page: int,
     *     per_page: int,
     *     min_width: int,
     *     min_height: int,
     *     category?: string
     * } $parameters
     * @return array{
     *     total: int,
     *     totalHits: int,
     *     hits: list<array<string, mixed>>,
     *     attribution: array{name: string, url: string}
     * }
     *
     * @throws ConnectionException
     * @throws RequestException
     */
    private function requestImages(string $apiKey, array $parameters): array
    {
        $response = Http::baseUrl((string) config('services.pixabay.url'))
            ->acceptJson()
            ->connectTimeout(3)
            ->timeout(10)
            ->retry(
                [200, 500],
                when: fn (Throwable $exception): bool => $exception instanceof ConnectionException
                    || ($exception instanceof RequestException && $exception->response->serverError()),
                throw: false,
            )
            ->get('/', [
                'key' => $apiKey,
                ...$parameters,
            ])
            ->throw();

        $payload = $response->json();

        if (! is_array($payload) || ! is_array($payload['hits'] ?? null)) {
            throw new UnexpectedValueException('Pixabay returned an invalid image search response.');
        }

        /** @var list<array<string, mixed>> $hits */
        $hits = array_values($payload['hits']);

        return [
            'total' => (int) ($payload['total'] ?? 0),
            'totalHits' => (int) ($payload['totalHits'] ?? 0),
            'hits' => $hits,
            'attribution' => [
                'name' => 'Pixabay',
                'url' => 'https://pixabay.com/',
            ],
        ];
    }

    private function validateSearchParameters(
        string $query,
        int $page,
        int $minWidth,
        int $minHeight,
    ): void {
        if (mb_strlen($query) > 100) {
            throw new InvalidArgumentException('The Pixabay search query may not exceed 100 characters.');
        }

        if ($page < 1) {
            throw new InvalidArgumentException('The Pixabay result page must be at least 1.');
        }

        if ($minWidth < 0 || $minHeight < 0) {
            throw new InvalidArgumentException('Pixabay minimum dimensions may not be negative.');
        }
    }
}

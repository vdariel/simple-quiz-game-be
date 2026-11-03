<?php

use App\Enums\PixabayCategory;
use App\Enums\PixabayImageType;

test('Pixabay image types match the API values', function () {
    expect(array_column(PixabayImageType::cases(), 'value'))->toBe([
        'all',
        'photo',
        'illustration',
        'vector',
    ]);
});

test('Pixabay categories match the API values', function () {
    expect(array_column(PixabayCategory::cases(), 'value'))->toBe([
        'backgrounds',
        'fashion',
        'nature',
        'science',
        'education',
        'feelings',
        'health',
        'people',
        'religion',
        'places',
        'animals',
        'industry',
        'computer',
        'food',
        'sports',
        'transportation',
        'travel',
        'buildings',
        'business',
        'music',
    ]);
});

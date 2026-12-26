<?php

declare(strict_types=1);

return [
    'curation_formats' => Awcodes\Curator\Enums\CurationFormats::toArray(),
    'curation_max_dimension' => 8192,
    'default_disk' => 'uploads',
    'default_directory' => null,
    'default_visibility' => 'public',
    'features' => [
        'curations' => true,
        'file_swap' => true,
        'directory_restriction' => false,
        'preserve_file_names' => false,
        'tenancy' => [
            'enabled' => false,
            'relationship_name' => null,
        ],
    ],
    'glide_token' => null, // set in AppServiceProvider from the app key, so no site needs a setting for it,
    'model' => Awcodes\Curator\Models\Media::class,
    'path_generator' => null,
    'resource' => [
        'label' => 'Media',
        'plural_label' => 'Media',
        'default_layout' => 'grid',
        'navigation' => [
            'group' => 'Content',
            'icon' => 'heroicon-o-photo',
            'sort' => 3,
            'should_register' => true,
            'should_show_badge' => false,
        ],
        'resource' => App\Filament\Resources\MediaResource::class,
        'pages' => [
            'create' => Awcodes\Curator\Resources\Media\Pages\CreateMedia::class,
            'edit' => Awcodes\Curator\Resources\Media\Pages\EditMedia::class,
            'index' => Awcodes\Curator\Resources\Media\Pages\ListMedia::class,
        ],
        'schemas' => [
            'form' => Awcodes\Curator\Resources\Media\Schemas\MediaForm::class,
        ],
        'tables' => [
            'table' => Awcodes\Curator\Resources\Media\Tables\MediaTable::class,
        ],
    ],
    'temporary_url_expiration' => 5,
    'url_provider' => Awcodes\Curator\Providers\GlideUrlProvider::class,
];

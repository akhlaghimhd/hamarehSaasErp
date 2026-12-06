<?php

namespace Tests\Feature\Modules\ProductCatalog;

use App\Modules\ProductCatalog\Services\ProductMediaPolicy;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProductCatalogMediaG01Test extends TestCase
{
    #[Test]
    public function rejects_invalid_kind(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ProductMediaPolicy::assertValid(['media_kind' => 'flash']);
    }

    #[Test]
    public function accepts_image_with_allowed_mime(): void
    {
        ProductMediaPolicy::assertValid([
            'media_kind' => 'image',
            'mime_type' => 'image/png',
            'byte_size' => 1024,
            'storage_driver' => 'local',
        ]);
        $this->assertTrue(true);
    }

    #[Test]
    public function rejects_oversized_image(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        ProductMediaPolicy::assertValid([
            'media_kind' => 'image',
            'byte_size' => ProductMediaPolicy::MAX_IMAGE_BYTES + 1,
        ]);
    }
}

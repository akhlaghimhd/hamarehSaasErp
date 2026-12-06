<?php

namespace Tests\Feature\Modules\ProductCatalog;

use App\Modules\ProductCatalog\Jobs\GenerateVariantsJob;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProductCatalogGenerateAsyncB03Test extends TestCase
{
    #[Test]
    public function job_class_is_queueable(): void
    {
        $this->assertTrue(class_exists(GenerateVariantsJob::class));
        $job = new GenerateVariantsJob(
            '00000000-0000-0000-0000-000000000001',
            '00000000-0000-0000-0000-000000000002',
            ['offset' => 0, 'limit' => 50],
            null
        );
        $this->assertSame(0, $job->options['offset']);
        $this->assertSame(50, $job->options['limit']);
        $this->assertTrue(in_array(\Illuminate\Contracts\Queue\ShouldQueue::class, class_implements($job) ?: [], true));
    }
}

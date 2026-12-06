<?php

namespace App\Modules\ProductCatalog\Controllers;

use App\Base\Controller;
use App\Modules\ProductCatalog\Services\ProductTagService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductCatalogTagController extends Controller
{
    public function __construct(
        private readonly ProductTagService $tags,
    ) {}

    public function index(): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->tags->listTags(),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        $data = $request->validate([
            'code' => ['required', 'string', 'max:50'],
            'name' => ['required', 'string', 'max:120'],
            'color_hex' => ['nullable', 'string', 'max:16'],
            'is_active' => ['nullable', 'boolean'],
        ]);

        try {
            $tag = $this->tags->createTag($data);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'data' => $tag], 201);
    }

    public function templateTagsIndex(string $productTemplateId): JsonResponse
    {
        return response()->json([
            'status' => 'success',
            'data' => $this->tags->listTemplateTags($productTemplateId),
        ]);
    }

    public function templateTagsSync(Request $request, string $productTemplateId): JsonResponse
    {
        $data = $request->validate([
            'tag_ids' => ['required', 'array'],
            'tag_ids.*' => ['uuid'],
        ]);

        try {
            $list = $this->tags->syncTemplateTags($productTemplateId, $data['tag_ids']);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json(['status' => 'success', 'data' => $list]);
    }
}

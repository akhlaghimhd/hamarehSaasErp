<?php

namespace App\Modules\ProductCatalog\Controllers;

use App\Base\Controller;
use App\Modules\ProductCatalog\Services\ProductVariantImageService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProductVariantImageController extends Controller
{
    public function __construct(
        private readonly ProductVariantImageService $imageService,
    ) {}

    public function index(string $productVariantId): JsonResponse
    {
        $items = $this->imageService->listForVariant($productVariantId);

        return response()->json(['status' => 'success', 'data' => $items]);
    }

    public function store(string $productVariantId, Request $request): JsonResponse
    {
        $request->validate([
            'image' => ['required', 'file', 'image', 'max:5120', 'mimes:jpeg,jpg,png,webp,gif'],
        ], [
            'image.required' => 'تصویر الزامی است.',
            'image.image' => 'فایل باید تصویر باشد.',
            'image.max' => 'حجم تصویر حداکثر ۵ مگابایت است.',
            'image.mimes' => 'فرمت مجاز: jpeg، png، webp، gif.',
        ]);

        try {
            $image = $this->imageService->upload($productVariantId, $request->file('image'));
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'تصویر اضافه شد.',
            'data' => $image,
        ], 201);
    }

    public function setPrimary(string $productVariantImageId): JsonResponse
    {
        try {
            $image = $this->imageService->setPrimary($productVariantImageId);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'تصویر شاخص تنظیم شد.',
            'data' => $image,
        ]);
    }

    public function destroy(string $productVariantImageId): JsonResponse
    {
        try {
            $this->imageService->delete($productVariantImageId);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['status' => 'error', 'message' => $e->getMessage()], 422);
        }

        return response()->json([
            'status' => 'success',
            'message' => 'تصویر حذف شد.',
        ]);
    }
}

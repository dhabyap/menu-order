<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductRequest;
use App\Services\EventLogger;
use App\Services\ProductImageService;
use App\Support\ActiveStore;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Manages the product catalog from the admin dashboard.
 */
class ProductController extends Controller
{
    public function __construct(
        private readonly ProductImageService $images,
        private readonly ActiveStore $activeStore,
    ) {}

    /**
     * Store a new menu item.
     */
    public function store(StoreProductRequest $request)
    {
        $data = $request->validated();
        $storeId = $this->activeStore->id();
        $categoryId = $this->syncCategory($data['category']);
        $imagePath = $request->hasFile('image') ? $this->images->store($request->file('image')) : null;

        $product = DB::table('products')->insert([
            'store_id' => $storeId,
            'category_id' => $categoryId,
            'prototype_id' => (string) Str::uuid(),
            'name' => $data['name'],
            'description' => $data['description'] ?? '',
            'price' => $data['price'],
            'image_path' => $imagePath,
            'labels' => json_encode($this->parseLabels($data['labels'] ?? '')),
            'options' => ($data['options_json'] ?? '[]') ?: '[]',
            'available' => true,
            'is_recommended' => $request->boolean('is_recommended'),
            'sort_order' => (int) DB::table('products')->where('store_id', $storeId)->max('sort_order') + 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        EventLogger::success('product.created', [
            'subject_type' => 'product',
            'subject_id' => $product,
            'name' => $data['name'],
            'price' => $data['price'],
        ]);

        return back()->with('success', 'Menu baru berhasil ditambahkan.');
    }

    /**
     * Update an existing menu item.
     */
    public function update(StoreProductRequest $request, int $id)
    {
        $data = $request->validated();
        $product = $this->findProduct($id);

        $categoryId = $this->syncCategory($data['category']);
        $imagePath = $product->image_path;

        if ($request->boolean('remove_image')) {
            $imagePath = null;
        }

        if ($request->hasFile('image')) {
            $imagePath = $this->images->store($request->file('image'));
        }

        DB::table('products')->where('id', $id)->update([
            'category_id' => $categoryId,
            'name' => $data['name'],
            'description' => $data['description'] ?? '',
            'price' => $data['price'],
            'image_path' => $imagePath,
            'labels' => json_encode($this->parseLabels($data['labels'] ?? '')),
            'options' => ($data['options_json'] ?? '[]') ?: '[]',
            'is_recommended' => $request->boolean('is_recommended'),
            'updated_at' => now(),
        ]);

        if ($product->image_path && $product->image_path !== $imagePath) {
            $this->images->delete($product->image_path);
        }

        EventLogger::success('product.updated', [
            'subject_type' => 'product',
            'subject_id' => $id,
            'name' => $data['name'],
            'changed_fields' => [
                'name' => $data['name'] !== $product->name,
                'price' => $data['price'] !== $product->price,
                'description' => ($data['description'] ?? '') !== $product->description,
                'image_path' => $imagePath !== $product->image_path,
            ],
        ]);

        return back()->with('success', 'Perubahan menu berhasil disimpan.');
    }

    /**
     * Toggle the availability flag of a menu item.
     */
    public function toggle(int $id)
    {
        $product = $this->findProduct($id);

        $nowAvailable = ! $product->available;

        DB::table('products')->where('id', $id)->update([
            'available' => $nowAvailable,
            'updated_at' => now(),
        ]);

        EventLogger::success($nowAvailable ? 'product.available' : 'product.unavailable', [
            'subject_type' => 'product',
            'subject_id' => $id,
            'name' => $product->name,
            'available' => $nowAvailable,
        ]);

        return back()->with('success', $nowAvailable
            ? 'Menu "'.$product->name.'" diaktifkan — tampil lagi di katalog.'
            : 'Menu "'.$product->name.'" ditandai habis — tidak tampil di katalog.');
    }

    /**
     * Delete a menu item and its stored image.
     */
    public function destroy(int $id)
    {
        $product = $this->findProduct($id);

        DB::table('products')->where('id', $id)->delete();
        $this->images->delete($product->image_path);

        EventLogger::success('product.deleted', [
            'subject_type' => 'product',
            'subject_id' => $id,
            'name' => $product->name,
        ]);

        return back()->with('success', 'Menu "'.$product->name.'" dihapus.');
    }

    /**
     * Update the display order of all products.
     */
    public function reorder(\Illuminate\Http\Request $request)
    {
        $storeId = $this->activeStore->id();
        $ownedIds = DB::table('products')->where('store_id', $storeId)->pluck('id')->all();

        $validated = $request->validate([
            'order' => 'required|array|min:1',
            'order.*' => ['integer', Rule::in($ownedIds)],
        ]);

        DB::transaction(function () use ($validated) {
            foreach ($validated['order'] as $position => $id) {
                DB::table('products')
                    ->where('id', $id)
                    ->update(['sort_order' => $position + 1]);
            }
        });

        return back()->with('success', 'Urutan menu berhasil disimpan.');
    }

    /**
     * Load a product that belongs to the active store, or fail with 404.
     *
     * Cross-store IDs must look like missing rows, not forbidden ones, so a
     * probe cannot confirm that another store's product exists.
     */
    private function findProduct(int $id): object
    {
        $product = DB::table('products')
            ->where('id', $id)
            ->where('store_id', $this->activeStore->id())
            ->first();

        abort_unless($product, 404);

        return $product;
    }

    /**
     * Create or update the category row matching the given name.
     */
    private function syncCategory(string $name): int
    {
        $storeId = $this->activeStore->id();
        $slug = Str::slug($name);

        DB::table('categories')->updateOrInsert(
            ['store_id' => $storeId, 'slug' => $slug],
            ['name' => $name, 'active' => true, 'updated_at' => now(), 'created_at' => now()]
        );

        return (int) DB::table('categories')
            ->where('store_id', $storeId)
            ->where('slug', $slug)
            ->value('id');
    }

    /**
     * Turn a comma separated label string into a clean list.
     *
     * @return array<int, string>
     */
    private function parseLabels(string $labels): array
    {
        return array_values(array_filter(array_map('trim', explode(',', $labels))));
    }
}

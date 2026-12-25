<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreProductRequest;
use App\Services\EventLogger;
use App\Services\PlanService;
use App\Services\ProductImageService;
use App\Support\CurrentStore;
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
        private readonly PlanService $plans,
    ) {}

    /**
     * Store a new menu item.
     */
    public function store(StoreProductRequest $request)
    {
        $store = CurrentStore::get();
        if (! $this->plans->canAddProduct($store)) {
            $limit = $this->plans->productLimit($store);

            return back()->withErrors([
                'plan' => "Paket Starter maksimal {$limit} menu. Upgrade ke paket Pro untuk menambah menu tanpa batas.",
            ]);
        }

        $data = $request->validated();
        $categoryId = $this->syncCategory($data['category']);
        $imagePath = $request->hasFile('image') ? $this->images->store($request->file('image')) : null;

        $product = DB::table('products')->insert([
            'store_id' => CurrentStore::id(),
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
            'sort_order' => CurrentStore::table('products')->max('sort_order') + 1,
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
        $product = CurrentStore::table('products')->where('id', $id)->first();
        abort_unless($product, 404);

        $categoryId = $this->syncCategory($data['category']);
        $imagePath = $product->image_path;

        if ($request->boolean('remove_image')) {
            $imagePath = null;
        }

        if ($request->hasFile('image')) {
            $imagePath = $this->images->store($request->file('image'));
        }

        CurrentStore::table('products')->where('id', $id)->update([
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
        $product = CurrentStore::table('products')->where('id', $id)->first();
        abort_unless($product, 404);

        $nowAvailable = ! $product->available;

        CurrentStore::table('products')->where('id', $id)->update([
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
        $product = CurrentStore::table('products')->where('id', $id)->first();
        abort_unless($product, 404);

        CurrentStore::table('products')->where('id', $id)->delete();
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
        $validated = $request->validate([
            'order' => 'required|array|min:1',
            'order.*' => ['integer', Rule::exists('products', 'id')->where('store_id', CurrentStore::id())],
        ]);

        DB::transaction(function () use ($validated) {
            foreach ($validated['order'] as $position => $id) {
                CurrentStore::table('products')
                    ->where('id', $id)
                    ->update(['sort_order' => $position + 1]);
            }
        });

        return back()->with('success', 'Urutan menu berhasil disimpan.');
    }

    /**
     * Create or update the category row matching the given name.
     */
    private function syncCategory(string $name): int
    {
        $slug = Str::slug($name);

        DB::table('categories')->updateOrInsert(
            ['store_id' => CurrentStore::id(), 'slug' => $slug],
            ['name' => $name, 'active' => true, 'updated_at' => now(), 'created_at' => now()]
        );

        return (int) CurrentStore::table('categories')->where('slug', $slug)->value('id');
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

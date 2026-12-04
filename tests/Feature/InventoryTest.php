<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\InventoryBatch;
use App\Models\InventoryItem;
use App\Models\Product;
use App\Models\RecipeVersion;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class InventoryTest extends TestCase
{
    use RefreshDatabase;

    private function user(string $role): User
    {
        return User::create([
            'name' => ucfirst($role),
            'email' => $role.'@test.local',
            'password' => 'password',
            'role' => $role,
            'status' => 'active',
        ]);
    }

    private function item(string $name = 'Es Krim', string $unit = 'ml'): InventoryItem
    {
        return InventoryItem::create([
            'name' => $name,
            'category' => 'raw_material',
            'base_unit' => $unit,
            'min_stock' => 0,
        ]);
    }

    private function product(string $name = 'Es Cone'): Product
    {
        $category = Category::firstOrCreate(['name' => 'Ice Cream']);

        return Product::create([
            'category_id' => $category->id,
            'name' => $name,
            'base_price' => 5000,
            'status' => 'active',
        ]);
    }

    public function test_receive_creates_a_batch_in_reserve_and_writes_the_ledger(): void
    {
        $batch = app(StockService::class)->receive($this->user('admin'), $this->item(), 100, 5000);

        $this->assertSame(100, $batch->reserve_qty);
        $this->assertSame(0, $batch->active_qty);
        $this->assertSame(5000, $batch->cost_total);

        $this->assertDatabaseHas('stock_movements', [
            'batch_id' => $batch->id,
            'type' => 'receipt',
            'to_location' => 'RESERVE',
            'quantity' => 100,
        ]);
    }

    public function test_transfer_is_only_allowed_when_active_is_empty(): void
    {
        $stock = app(StockService::class);
        $admin = $this->user('admin');
        $item = $this->item();

        $stock->receive($admin, $item, 100, 1000);
        $stock->transfer($admin, $item, 30);

        $level = $stock->levels([$item->id])[$item->id];
        $this->assertSame(70, $level['reserve']);
        $this->assertSame(30, $level['active']);

        $this->expectException(ValidationException::class);
        $stock->transfer($admin, $item, 10);
    }

    public function test_transfer_moves_the_oldest_batch_first(): void
    {
        $stock = app(StockService::class);
        $admin = $this->user('admin');
        $item = $this->item();

        $first = $stock->receive($admin, $item, 50, 500);
        $second = $stock->receive($admin, $item, 50, 900);

        $stock->transfer($admin, $item, 70);

        $first = $first->fresh();
        $second = $second->fresh();

        $this->assertSame([0, 50], [$first->reserve_qty, $first->active_qty]);
        $this->assertSame([30, 20], [$second->reserve_qty, $second->active_qty]);
    }

    public function test_transfer_cannot_exceed_reserve(): void
    {
        $stock = app(StockService::class);
        $admin = $this->user('admin');
        $item = $this->item();

        $stock->receive($admin, $item, 10, 100);

        $this->expectException(ValidationException::class);
        $stock->transfer($admin, $item, 11);
    }

    public function test_product_capacity_follows_the_current_recipe_and_available_stock(): void
    {
        $stock = app(StockService::class);
        $admin = $this->user('admin');
        $item = $this->item();
        $tracked = $this->product('Es Cone');
        $untracked = $this->product('Air Mineral');

        $version = RecipeVersion::create([
            'product_id' => $tracked->id,
            'version_no' => 1,
            'is_current' => true,
            'verified_by' => $admin->id,
            'verified_at' => now(),
        ]);
        $version->components()->create(['inventory_item_id' => $item->id, 'quantity' => 80]);

        $stock->receive($admin, $item, 1000, 20000);
        $stock->transfer($admin, $item, 400);

        $capacity = $stock->productCapacity([$tracked->id, $untracked->id]);
        $this->assertSame(5, $capacity[$tracked->id]);
        $this->assertNull($capacity[$untracked->id]);

        // 80 ml ditahan order -> sisa tersedia 320 ml = 4 porsi
        InventoryBatch::firstOrFail()->update(['held_qty' => 80]);

        $this->assertSame(4, $stock->productCapacity([$tracked->id])[$tracked->id]);
    }

    public function test_owner_recipe_update_creates_versions_only_when_something_changes(): void
    {
        $owner = $this->user('owner');
        $product = $this->product();
        $item = $this->item();

        $payload = ['components' => [['inventory_item_id' => $item->id, 'quantity' => 80]]];
        $url = route('owner.products.recipe.update', $product);

        $this->actingAs($owner)->put($url, $payload)->assertRedirect();
        $this->assertSame(1, RecipeVersion::where('product_id', $product->id)->count());

        // resep sama -> tidak ada versi baru
        $this->actingAs($owner)->put($url, $payload)->assertRedirect();
        $this->assertSame(1, RecipeVersion::where('product_id', $product->id)->count());

        // resep berubah -> versi 2 aktif, versi 1 non-aktif
        $payload['components'][0]['quantity'] = 90;
        $this->actingAs($owner)->put($url, $payload)->assertRedirect();

        $this->assertSame(2, RecipeVersion::where('product_id', $product->id)->count());
        $this->assertDatabaseHas('recipe_versions', ['version_no' => 2, 'is_current' => true]);
        $this->assertDatabaseHas('recipe_versions', ['version_no' => 1, 'is_current' => false]);
    }

    public function test_only_admin_can_receive_stock(): void
    {
        $item = $this->item();
        $payload = ['inventory_item_id' => $item->id, 'quantity' => 50, 'total_cost' => 1000];

        $this->actingAs($this->user('owner'))
            ->post(route('pos.inventory.receive'), $payload)
            ->assertForbidden();

        $this->actingAs($this->user('admin'))
            ->post(route('pos.inventory.receive'), $payload)
            ->assertRedirect();

        $this->assertDatabaseCount('inventory_batches', 1);
    }
}
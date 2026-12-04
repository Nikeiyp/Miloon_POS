<?php

namespace Database\Seeders;

use App\Models\InventoryItem;
use App\Models\Modifier;
use App\Models\ModifierComponent;
use App\Models\Product;
use App\Models\RecipeVersion;
use App\Models\User;
use App\Services\StockService;
use Illuminate\Database\Seeder;

class InventorySeeder extends Seeder
{
    public function run(): void
    {
        $owner = User::where('role', 'owner')->firstOrFail();
        $stock = app(StockService::class);

        // nama => [kategori, satuan, stok minimum]
        $itemDefs = [
            'Es Lollypop jadi' => ['finished_good', 'pcs', 10],
            'Chocodip jadi' => ['finished_good', 'pcs', 10],
            'Choconut jadi' => ['finished_good', 'pcs', 10],
            'Es Krim Vanila' => ['raw_material', 'ml', 2000],
            'Cone' => ['packaging', 'pcs', 20],
            'Roti Tawar' => ['raw_material', 'pcs', 10],
            'Saus Cokelat' => ['raw_material', 'ml', 300],
            'Oreo' => ['raw_material', 'pcs', 20],
            'Milo' => ['raw_material', 'g', 200],
            'Marshmallow' => ['raw_material', 'pcs', 50],
            'Kentang Beku' => ['raw_material', 'g', 2000],
            'Saus Mayo' => ['raw_material', 'ml', 200],
            'Saus Keju' => ['raw_material', 'ml', 200],
            'Keju Parut' => ['raw_material', 'g', 100],
            'Mini Gordon Bleu' => ['raw_material', 'pcs', 20],
            'Sosis Cocktail' => ['raw_material', 'pcs', 20],
            'Saus Tartar' => ['raw_material', 'ml', 150],
        ];

        // nama => [jumlah diterima, jumlah langsung ke Active, total harga Rp]
        $stockPlan = [
            'Es Lollypop jadi' => [24, 4, 24000],
            'Chocodip jadi' => [30, 12, 90000],
            'Choconut jadi' => [30, 12, 90000],
            'Es Krim Vanila' => [10000, 4000, 200000],
            'Cone' => [100, 30, 50000],
            'Roti Tawar' => [60, 20, 30000],
            'Saus Cokelat' => [2000, 500, 60000],
            'Oreo' => [100, 40, 100000],
            'Milo' => [1000, 300, 40000],
            'Marshmallow' => [200, 80, 60000],
            'Kentang Beku' => [10000, 3000, 150000],
            'Saus Mayo' => [1000, 300, 25000],
            'Saus Keju' => [1000, 300, 40000],
            'Keju Parut' => [500, 200, 30000],
            'Mini Gordon Bleu' => [100, 40, 150000],
            'Sosis Cocktail' => [100, 40, 60000],
            'Saus Tartar' => [800, 300, 30000],
        ];

        // produk => [bahan => takaran per porsi]
        $recipes = [
            'Es Lollypop' => ['Es Lollypop jadi' => 1],
            'Chocodip' => ['Chocodip jadi' => 1],
            'Choconut' => ['Choconut jadi' => 1],
            'Es Cone' => ['Es Krim Vanila' => 80, 'Cone' => 1],
            'Es Cemil' => ['Es Krim Vanila' => 80, 'Roti Tawar' => 2],
            'Kentang Ori' => ['Kentang Beku' => 150, 'Saus Mayo' => 15],
            'Mini Chicken Gordon Bleu' => ['Mini Gordon Bleu' => 4],
            'Cocktail Sausage' => ['Sosis Cocktail' => 5],
            'CheeseTang' => ['Kentang Beku' => 150, 'Saus Keju' => 20, 'Keju Parut' => 10],
            'TangChick' => ['Kentang Beku' => 150, 'Mini Gordon Bleu' => 4, 'Saus Tartar' => 15],
        ];

        // topping => [bahan => takaran]
        $modifierComponents = [
            'Topping Oreo' => ['Oreo' => 2],
            'Topping Milo' => ['Milo' => 10],
            'Marshmallow' => ['Marshmallow' => 3],
            'Saus Cokelat' => ['Saus Cokelat' => 15],
            'Extra Kentang' => ['Kentang Beku' => 100],
        ];

        $items = [];

        foreach ($itemDefs as $name => [$category, $unit, $min]) {
            $items[$name] = InventoryItem::firstOrCreate(
                ['name' => $name],
                ['category' => $category, 'base_unit' => $unit, 'min_stock' => $min, 'is_active' => true],
            );
        }

        foreach ($stockPlan as $name => [$received, $toActive, $cost]) {
            $item = $items[$name];

            if ($item->batches()->exists()) {
                continue;
            }

            $stock->receive($owner, $item, $received, $cost);

            if ($toActive > 0) {
                $stock->transfer($owner, $item, $toActive);
            }
        }

        foreach ($recipes as $productName => $components) {
            $product = Product::where('name', $productName)->first();

            if (! $product || RecipeVersion::where('product_id', $product->id)->exists()) {
                continue;
            }

            $version = RecipeVersion::create([
                'product_id' => $product->id,
                'version_no' => 1,
                'is_current' => true,
                'verified_by' => $owner->id,
                'verified_at' => now(),
            ]);

            foreach ($components as $itemName => $quantity) {
                $version->components()->create([
                    'inventory_item_id' => $items[$itemName]->id,
                    'quantity' => $quantity,
                ]);
            }
        }

        foreach ($modifierComponents as $modifierName => $components) {
            $modifier = Modifier::where('name', $modifierName)->first();

            if (! $modifier || ModifierComponent::where('modifier_id', $modifier->id)->exists()) {
                continue;
            }

            foreach ($components as $itemName => $quantity) {
                ModifierComponent::create([
                    'modifier_id' => $modifier->id,
                    'inventory_item_id' => $items[$itemName]->id,
                    'quantity' => $quantity,
                ]);
            }
        }
    }
}
<?php

namespace Database\Seeders;

use App\Models\Category;
use App\Models\Modifier;
use App\Models\Product;
use App\Models\User;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        User::create([
            'name' => 'Arasha',
            'email' => 'owner@miloon.test',
            'password' => 'password',
            'role' => 'owner',
        ]);

        User::create([
            'name' => 'Ara',
            'email' => 'admin@miloon.test',
            'password' => 'password',
            'role' => 'admin',
        ]);

        // [nama, deskripsi, harga, status]
        $catalog = [
            'Ice Cream' => [
                ['Es Lollypop', 'Es Krim Stik Rasa Buah', 2000, 'active'],
                ['Chocodip', 'Es Krim Stik Cokelat dengan balutan cokelat', 5000, 'active'],
                ['Choconut', 'Es Krim Stik Vanila dengan cokelat dan kacang', 5000, 'active'],
                ['Es Cone', 'Es Krim dengan Cone · Saus Cokelat', 5000, 'active'],
                ['Es Cemil', 'Es Krim dengan Roti Tawar · 2 Topping', 10000, 'active'],
            ],
            'Food' => [
                ['Kentang Ori', 'Kentang Goreng · Saus Mayo', 10000, 'active'],
                ['Mini Chicken Gordon Bleu', '4Pcs', 10000, 'active'],
                ['Cocktail Sausage', '5Pcs', 10000, 'active'],
                ['CheeseTang', 'Kentang Goreng · Saus Keju · Parutan Keju', 12000, 'active'],
                ['TangChick', 'Kentang Goreng · Mini Gordon Bleu · Saus Tartar', 20000, 'unavailable'],
            ],
            'Frozen Food' => [],   // diisi lewat CRUD di Step 4
        ];

        foreach (array_keys($catalog) as $i => $categoryName) {
            $category = Category::create(['name' => $categoryName, 'sort_order' => $i + 1]);

            foreach ($catalog[$categoryName] as [$name, $description, $price, $status]) {
                Product::create([
                    'category_id' => $category->id,
                    'name' => $name,
                    'description' => $description,
                    'base_price' => $price,
                    'status' => $status,
                ]);
            }
        }

        // Harga topping hanya dummy, sesuaikan sendiri
        $modifiers = collect([
            'Topping Oreo' => 2000,
            'Topping Milo' => 2000,
            'Marshmallow' => 2000,
            'Saus Cokelat' => 0,
            'Extra Kentang' => 8000,
        ])->map(fn ($price, $name) => Modifier::create(['name' => $name, 'price_delta' => $price]));

        $attach = [
            'Es Cemil' => ['Topping Oreo', 'Topping Milo', 'Marshmallow', 'Saus Cokelat'],
            'Es Cone' => ['Marshmallow', 'Saus Cokelat', 'Topping Oreo'],
            'Kentang Ori' => ['Extra Kentang'],
            'CheeseTang' => ['Extra Kentang'],
        ];

        foreach ($attach as $productName => $names) {
            Product::where('name', $productName)->firstOrFail()
                ->modifiers()
                ->sync(collect($names)->map(fn ($n) => $modifiers[$n]->id)->all());
        }
    }
}
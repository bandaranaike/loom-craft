<?php

namespace Database\Seeders;

use App\Models\ProductCategory;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class ProductCategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        DB::transaction(function (): void {
            foreach ([
                [
                    'name' => 'Wall Hangers',
                    'slug' => 'wall-hangers',
                    'description' => 'Handloom wall hangings woven by artisans in Thalagune, Sri Lanka.',
                    'sort_order' => 1,
                ],
                [
                    'name' => 'Cushion Covers',
                    'slug' => 'cushion-covers',
                    'description' => 'Handwoven cushion covers that bring Sri Lankan craft into the home.',
                    'sort_order' => 2,
                ],
                [
                    'name' => 'Bags',
                    'slug' => 'bags',
                    'description' => 'Handloom bags made by the weaving community of Thalagune.',
                    'sort_order' => 3,
                ],
                [
                    'name' => 'Table Runners',
                    'slug' => 'table-runners',
                    'description' => 'Handwoven table runners for everyday dining and special gatherings.',
                    'sort_order' => 4,
                ],
                [
                    'name' => 'Placemats',
                    'slug' => 'placemats',
                    'description' => 'Handloom placemats crafted for a warm, considered table setting.',
                    'sort_order' => 5,
                ],
            ] as $category) {
                ProductCategory::query()->updateOrCreate(
                    ['slug' => $category['slug']],
                    [
                        'name' => $category['name'],
                        'description' => $category['description'],
                        'discount_percentage' => null,
                        'is_active' => true,
                        'sort_order' => $category['sort_order'],
                    ],
                );
            }
        });
    }
}

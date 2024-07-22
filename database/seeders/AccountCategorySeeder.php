<?php

namespace Database\Seeders;

use Faker\Factory as Faker;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class AccountCategorySeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        //
        $faker = Faker::create();


        DB::table('account_categories')->insert([
            'name' => 'Tuition Fees',
            'category_type' => 'Income',
            'description' => 'Revenue from student fees for courses.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('account_categories')->insert([
            'name' => 'NADRA',
            'category_type' => 'Income',
            'description' => 'NADRA',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('account_categories')->insert([
            'name' => 'Miscellaneous',
            'category_type' => 'Income',
            'description' => 'Miscellaneous Income',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('account_categories')->insert([
//            'name' => 'Salaries and Wages',
            'name' => 'Teachers Shares',
            'category_type' => 'Expense',
            'description' => 'Payments to faculty, staff, and administrative personnel.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('account_categories')->insert([
            'name' => 'Rent',
            'category_type' => 'Expense',
            'description' => 'Rent of the institute.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('account_categories')->insert([
            'name' => 'Phone DSL EVO',
            'category_type' => 'Expense',
            'description' => 'Phone DSL EVO bill payments',
            'created_at' => now(),
            'updated_at' => now(),
        ]);



        DB::table('account_categories')->insert([
            'name' => 'Electricity Bill',
            'category_type' => 'Expense',
            'description' => 'Expenses for electricity, water, gas, and other utilities.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('account_categories')->insert([
            'name' => 'LED Installment ',
            'category_type' => 'Expense',
            'description' => 'LED Installment',
            'created_at' => now(),
            'updated_at' => now(),
        ]);


        DB::table('account_categories')->insert([
            'name' => 'Refreshment',
            'category_type' => 'Expense',
            'description' => 'Refreshment',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('account_categories')->insert([
            'name' => 'Hardware Software',
            'category_type' => 'Expense',
            'description' => 'Hardware Software',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('account_categories')->insert([
            'name' => 'Stationery',
            'category_type' => 'Expense',
            'description' => 'Stationery',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('account_categories')->insert([
            'name' => 'Photocopy',
            'category_type' => 'Expense',
            'description' => 'Photocopy',
            'created_at' => now(),
            'updated_at' => now(),
        ]);


        DB::table('account_categories')->insert([
            'name' => 'Miscellaneous',
            'category_type' => 'Expense',
            'description' => 'Miscellaneous',
            'created_at' => now(),
            'updated_at' => now(),
        ]);


        DB::table('account_categories')->insert([
            'name' => 'Government Grants',
            'category_type' => 'Income',
            'description' => 'Funding received from local, state, or federal government.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('account_categories')->insert([
            'name' => 'Research Grants',
            'category_type' => 'Income',
            'description' => 'Specific funding received for research projects.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('account_categories')->insert([
            'name' => 'Donations and Endowments',
            'category_type' => 'Income',
            'description' => 'Contributions from alumni and other donors.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('account_categories')->insert([
            'name' => 'Corporate Sponsorships',
            'category_type' => 'Income',
            'description' => 'Funds from companies for specific programs or events.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('account_categories')->insert([
            'name' => 'Continuing Education',
            'category_type' => 'Income',
            'description' => 'Income from non-degree programs and short courses.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('account_categories')->insert([
            'name' => 'Online Courses',
            'category_type' => 'Income',
            'description' => 'Revenue from web-based courses.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('account_categories')->insert([
            'name' => 'Investment Income',
            'category_type' => 'Income',
            'description' => 'Earnings from institutional investments.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('account_categories')->insert([
            'name' => 'Rental Income',
            'category_type' => 'Income',
            'description' => 'Income from renting out institute facilities.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('account_categories')->insert([
            'name' => 'Conferences and Workshops',
            'category_type' => 'Income',
            'description' => 'Fees collected from hosting academic and professional gatherings.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);


        DB::table('account_categories')->insert([
            'name' => 'Benefits and Pensions',
            'category_type' => 'Expense',
            'description' => 'Costs associated with employee benefits like health insurance and retirement plans.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('account_categories')->insert([
            'name' => 'Scholarships and Financial Aid',
            'category_type' => 'Expense',
            'description' => 'Funds allocated to assist students financially.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('account_categories')->insert([
            'name' => 'Utilities',
            'category_type' => 'Expense',
            'description' => 'Expenses for electricity, water, gas, and other utilities.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('account_categories')->insert([
            'name' => 'Maintenance and Repairs',
            'category_type' => 'Expense',
            'description' => 'Costs for upkeep of buildings and facilities.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('account_categories')->insert([
            'name' => 'Equipment and Supplies',
            'category_type' => 'Expense',
            'description' => 'Expenditure on educational and office supplies.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('account_categories')->insert([
            'name' => 'Technology and Software',
            'category_type' => 'Expense',
            'description' => 'Investment in IT infrastructure and software licenses.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('account_categories')->insert([
            'name' => 'Research Expenses',
            'category_type' => 'Expense',
            'description' => 'Costs related to conducting research, including materials and equipment.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('account_categories')->insert([
            'name' => 'Travel and Conferences',
            'category_type' => 'Expense',
            'description' => 'Expenses for faculty and staff attending external events and meetings.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        DB::table('account_categories')->insert([
            'name' => 'Marketing and Recruitment',
            'category_type' => 'Expense',
            'description' => 'Costs associated with attracting new students and promoting the institution.',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}

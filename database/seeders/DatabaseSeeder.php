<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    use WithoutModelEvents;

    /**
     * Seed the application's database.
     */
    public function run(): void
    {
        // Estrutural (todos os ambientes): catálogo oficial de aplicações e provedores, sem dados comerciais.
        $this->call(PlatformModuleSeeder::class);

        // Demonstração (contas com senha conhecida, empresas, vendas e documentos fictícios): somente local e testes.
        // Cada seeder abaixo também recusa a execução fora desses ambientes, inclusive quando chamado com --class.
        if (! app()->environment(['local', 'testing'])) {
            $this->command?->warn('Dados de demonstração não são criados neste ambiente ('.app()->environment().').');

            return;
        }

        $this->call([
            CustomerDemoSeeder::class,
            ProductDemoSeeder::class,
            PurchaseDemoSeeder::class,
            SalesDemoSeeder::class,
            FinanceDemoSeeder::class,
            PosDemoSeeder::class,
            StockDemoSeeder::class,
            PaymentsDemoSeeder::class,
            FiscalDemoSeeder::class,
        ]);
    }
}

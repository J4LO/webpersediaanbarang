<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suppliers', function (Blueprint $table): void {
            $table->string('id', 30)->primary();
            $table->string('name', 120);
            $table->string('contact_name', 120);
            $table->string('address', 255);
            $table->string('email', 191);
            $table->string('phone', 30);
            $table->timestamps();
        });

        Schema::create('barangs', function (Blueprint $table): void {
            $table->string('id', 30)->primary();
            $table->string('name', 120);
            $table->string('category', 100);
            $table->string('unit', 50);
            $table->decimal('price', 15, 2);
            $table->timestamps();
        });

        // Preserve only imported masters when initializing a clean database.
        if (config('inventory.importing_master', false)) {
            return;
        }

        $now = now();

        DB::table('suppliers')->insert([
            ['id' => 'SUP-001', 'name' => 'PT Atlas Niaga', 'contact_name' => 'Mercy Natalia', 'email' => 'mercy@atlasniaga.co.id', 'address' => 'Jl. Dr. Sutomo No. 18, Jakarta Pusat', 'phone' => '0812-1456-7788', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'SUP-002', 'name' => 'CV Bintang Sumber', 'contact_name' => 'Rizki Pratama', 'email' => 'rizki@bintangsumber.id', 'address' => 'Jl. M.H. Thamrin No. 22, Bandung', 'phone' => '0813-9087-6612', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'SUP-003', 'name' => 'PT Cakra Industri', 'contact_name' => 'Dewi Anggraeni', 'email' => 'dewi@cakraindustri.com', 'address' => 'Jl. Pahlawan No. 9, Semarang', 'phone' => '0821-3344-9001', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'SUP-004', 'name' => 'UD Delta Logistik', 'contact_name' => 'Andri Wijaya', 'email' => 'andri@deltalogistik.co.id', 'address' => 'Jl. Ahmad Yani No. 34, Surabaya', 'phone' => '0819-2233-1100', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'SUP-005', 'name' => 'PT Era Konstruksi', 'contact_name' => 'Fani Oktavia', 'email' => 'fani@erakonstruksi.id', 'address' => 'Jl. Sultan Agung No. 11, Yogyakarta', 'phone' => '0817-4455-7621', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'SUP-006', 'name' => 'PT Fortuna Makmur', 'contact_name' => 'Hendra Setiawan', 'email' => 'hendra@fortunamakmur.co.id', 'address' => 'Jl. Kawi Atas No. 7, Malang', 'phone' => '0822-1888-0092', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'SUP-007', 'name' => 'CV Garuda Prima', 'contact_name' => 'Indah Melati', 'email' => 'indah@garudaprima.id', 'address' => 'Jl. Slamet Riyadi No. 55, Solo', 'phone' => '0813-5534-8210', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'SUP-008', 'name' => 'PT Harmoni Abadi', 'contact_name' => 'Johan Simanjuntak', 'email' => 'johan@harmoniabadi.com', 'address' => 'Jl. Gatot Subroto No. 6, Medan', 'phone' => '0815-6721-3345', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'SUP-009', 'name' => 'CV Inti Karya', 'contact_name' => 'Karin Amelia', 'email' => 'karin@intikarya.id', 'address' => 'Jl. Veteran No. 88, Palembang', 'phone' => '0821-9921-1187', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'SUP-010', 'name' => 'PT Jaya Distribusi', 'contact_name' => 'Lukman Hakim', 'email' => 'lukman@jayadistribusi.co.id', 'address' => 'Jl. Diponegoro No. 17, Makassar', 'phone' => '0812-6677-9913', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'SUP-011', 'name' => 'CV Kencana Trada', 'contact_name' => 'Maya Safitri', 'email' => 'maya@kencanatrada.id', 'address' => 'Jl. Bypass Ngurah Rai No. 19, Denpasar', 'phone' => '0818-7744-2291', 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'SUP-012', 'name' => 'PT Langit Timur', 'contact_name' => 'Naufal Ilham', 'email' => 'naufal@langittimur.com', 'address' => 'Jl. Yos Sudarso No. 45, Balikpapan', 'phone' => '0823-1100-5548', 'created_at' => $now, 'updated_at' => $now],
        ]);

        DB::table('barangs')->insert([
            ['id' => 'BRG-001', 'name' => 'Aki NS40', 'category' => 'Aki Kendaraan', 'unit' => 'Unit', 'price' => 625000, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'BRG-002', 'name' => 'Aki N70', 'category' => 'Aki Kendaraan', 'unit' => 'Unit', 'price' => 920000, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'BRG-003', 'name' => 'Oli Mesin 5W-30', 'category' => 'Pelumas', 'unit' => 'Botol', 'price' => 145000, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'BRG-004', 'name' => 'Filter Udara', 'category' => 'Sparepart', 'unit' => 'Pcs', 'price' => 85000, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'BRG-005', 'name' => 'Kampas Rem Depan', 'category' => 'Sparepart', 'unit' => 'Set', 'price' => 175000, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'BRG-006', 'name' => 'Coolant Radiator', 'category' => 'Chemical', 'unit' => 'Botol', 'price' => 78000, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'BRG-007', 'name' => 'Busi Iridium', 'category' => 'Sparepart', 'unit' => 'Pcs', 'price' => 98000, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'BRG-008', 'name' => 'Wiper Blade 18"', 'category' => 'Aksesoris', 'unit' => 'Pcs', 'price' => 52000, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'BRG-009', 'name' => 'Ban Dalam 14"', 'category' => 'Ban', 'unit' => 'Pcs', 'price' => 64000, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'BRG-010', 'name' => 'Ban Luar 14"', 'category' => 'Ban', 'unit' => 'Pcs', 'price' => 385000, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'BRG-011', 'name' => 'Lampu LED H4', 'category' => 'Kelistrikan', 'unit' => 'Pcs', 'price' => 132000, 'created_at' => $now, 'updated_at' => $now],
            ['id' => 'BRG-012', 'name' => 'Kabel Jumper', 'category' => 'Tools', 'unit' => 'Set', 'price' => 210000, 'created_at' => $now, 'updated_at' => $now],
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('barangs');
        Schema::dropIfExists('suppliers');
    }
};

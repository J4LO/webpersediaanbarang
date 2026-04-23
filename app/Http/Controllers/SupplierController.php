<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\View\View;

class SupplierController extends Controller
{
    public function index(Request $request): View
    {
        $search = trim((string) $request->query('q', ''));

        $suppliers = $this->supplierData()
            ->when($search !== '', function (Collection $collection) use ($search): Collection {
                $keyword = mb_strtolower($search);

                return $collection->filter(function (array $supplier) use ($keyword): bool {
                    return str_contains(mb_strtolower($supplier['name']), $keyword)
                        || str_contains(mb_strtolower($supplier['id']), $keyword)
                        || str_contains(mb_strtolower($supplier['contact_name']), $keyword)
                        || str_contains(mb_strtolower($supplier['email']), $keyword)
                        || str_contains(mb_strtolower($supplier['address']), $keyword)
                        || str_contains(mb_strtolower($supplier['phone']), $keyword);
                })->values();
            });

        $perPage = 8;
        $currentPage = LengthAwarePaginator::resolveCurrentPage();

        $paginatedSuppliers = new LengthAwarePaginator(
            $suppliers->forPage($currentPage, $perPage)->values(),
            $suppliers->count(),
            $perPage,
            $currentPage,
            [
                'path' => LengthAwarePaginator::resolveCurrentPath(),
                'pageName' => 'page',
            ]
        );

        $paginatedSuppliers->appends($request->query());

        return view('suppliers.index', [
            'suppliers' => $paginatedSuppliers,
            'search' => $search,
        ]);
    }

    private function supplierData(): Collection
    {
        return collect([
            [
                'id' => 'SUP-001',
                'name' => 'PT Atlas Niaga',
                'contact_name' => 'Mercy Natalia',
                'email' => 'mercy@atlasniaga.co.id',
                'address' => 'Jl. Dr. Sutomo No. 18, Jakarta Pusat',
                'phone' => '0812-1456-7788',
            ],
            [
                'id' => 'SUP-002',
                'name' => 'CV Bintang Sumber',
                'contact_name' => 'Rizki Pratama',
                'email' => 'rizki@bintangsumber.id',
                'address' => 'Jl. M.H. Thamrin No. 22, Bandung',
                'phone' => '0813-9087-6612',
            ],
            [
                'id' => 'SUP-003',
                'name' => 'PT Cakra Industri',
                'contact_name' => 'Dewi Anggraeni',
                'email' => 'dewi@cakraindustri.com',
                'address' => 'Jl. Pahlawan No. 9, Semarang',
                'phone' => '0821-3344-9001',
            ],
            [
                'id' => 'SUP-004',
                'name' => 'UD Delta Logistik',
                'contact_name' => 'Andri Wijaya',
                'email' => 'andri@deltalogistik.co.id',
                'address' => 'Jl. Ahmad Yani No. 34, Surabaya',
                'phone' => '0819-2233-1100',
            ],
            [
                'id' => 'SUP-005',
                'name' => 'PT Era Konstruksi',
                'contact_name' => 'Fani Oktavia',
                'email' => 'fani@erakonstruksi.id',
                'address' => 'Jl. Sultan Agung No. 11, Yogyakarta',
                'phone' => '0817-4455-7621',
            ],
            [
                'id' => 'SUP-006',
                'name' => 'PT Fortuna Makmur',
                'contact_name' => 'Hendra Setiawan',
                'email' => 'hendra@fortunamakmur.co.id',
                'address' => 'Jl. Kawi Atas No. 7, Malang',
                'phone' => '0822-1888-0092',
            ],
            [
                'id' => 'SUP-007',
                'name' => 'CV Garuda Prima',
                'contact_name' => 'Indah Melati',
                'email' => 'indah@garudaprima.id',
                'address' => 'Jl. Slamet Riyadi No. 55, Solo',
                'phone' => '0813-5534-8210',
            ],
            [
                'id' => 'SUP-008',
                'name' => 'PT Harmoni Abadi',
                'contact_name' => 'Johan Simanjuntak',
                'email' => 'johan@harmoniabadi.com',
                'address' => 'Jl. Gatot Subroto No. 6, Medan',
                'phone' => '0815-6721-3345',
            ],
            [
                'id' => 'SUP-009',
                'name' => 'CV Inti Karya',
                'contact_name' => 'Karin Amelia',
                'email' => 'karin@intikarya.id',
                'address' => 'Jl. Veteran No. 88, Palembang',
                'phone' => '0821-9921-1187',
            ],
            [
                'id' => 'SUP-010',
                'name' => 'PT Jaya Distribusi',
                'contact_name' => 'Lukman Hakim',
                'email' => 'lukman@jayadistribusi.co.id',
                'address' => 'Jl. Diponegoro No. 17, Makassar',
                'phone' => '0812-6677-9913',
            ],
            [
                'id' => 'SUP-011',
                'name' => 'CV Kencana Trada',
                'contact_name' => 'Maya Safitri',
                'email' => 'maya@kencanatrada.id',
                'address' => 'Jl. Bypass Ngurah Rai No. 19, Denpasar',
                'phone' => '0818-7744-2291',
            ],
            [
                'id' => 'SUP-012',
                'name' => 'PT Langit Timur',
                'contact_name' => 'Naufal Ilham',
                'email' => 'naufal@langittimur.com',
                'address' => 'Jl. Yos Sudarso No. 45, Balikpapan',
                'phone' => '0823-1100-5548',
            ],
        ]);
    }
}

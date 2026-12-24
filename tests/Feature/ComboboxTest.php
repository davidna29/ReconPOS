<?php

namespace Tests\Feature;

use App\Models\Supplier;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Penanda combobox (searchable dropdown) pada pemilih supplier / cabang / merk.
 * Perilaku JS diuji manual di browser; di sini dipastikan markup & fallback <select> ada.
 */
class ComboboxTest extends TestCase
{
    use RefreshDatabase;

    private function authUser(): User
    {
        $u = User::create(['name' => 'Admin', 'email' => 'combo@a.id', 'password' => 'pass1234']);
        $this->actingAs($u);

        return $u;
    }

    public function test_halaman_dengan_pemilih_panjang_memakai_combobox(): void
    {
        $this->authUser();
        Supplier::create(['nama' => 'PT. SUMBER BAN PANJANG', 'kontak' => '0811']);

        $halaman = [
            'pembelian.create' => ['name="supplier_id"'],
            'pembelian.bayar-bulk.index' => ['name="supplier_id"'],
            'pembelian.invoice-hutang' => ['name="supplier"'],
            'beban-hutang.index' => ['name="supplier"'],
            'rekap-stok.index' => ['name="merk"'],
            'barang.index' => ['name="merk"'],
            'karyawan.index' => ['name="cabang"'],
        ];

        foreach ($halaman as $route => $selects) {
            $html = $this->get(route($route))->assertOk()->getContent();
            $this->assertStringContainsString('data-combobox', $html, "Combobox tidak ada di {$route}");
            if (! in_array($route, ['barang.index', 'karyawan.index'], true)) {
                // Dua halaman itu memakai select di dalam string toolbar (wrapper dibuat oleh JS).
                $this->assertStringContainsString('combo-wrap', $html, "Wrapper combobox tidak ada di {$route}");
            }
            foreach ($selects as $select) {
                // fallback native select tetap dirender (bekerja tanpa JS)
                $this->assertStringContainsString($select, $html, "Select {$select} hilang di {$route}");
            }
        }
    }

    public function test_opsi_supplier_tetap_dirender_untuk_pencarian_client(): void
    {
        $this->authUser();
        Supplier::create(['nama' => 'PT. ALFA BAN', 'kontak' => '0811']);
        Supplier::create(['nama' => 'PT. BETA BAN', 'kontak' => '0812']);

        $html = $this->get(route('pembelian.bayar-bulk.index'))->assertOk()->getContent();
        $this->assertStringContainsString('PT. ALFA BAN', $html);
        $this->assertStringContainsString('PT. BETA BAN', $html);
        $this->assertStringContainsString('data-placeholder="Cari supplier', $html);
    }
}

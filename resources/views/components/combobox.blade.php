{{--
    Searchable select / combobox.
    Render <select> asli (tetap berfungsi tanpa JS), lalu ditingkatkan otomatis oleh
    app.js menjadi kotak cari + daftar opsi (select[data-combobox]).

    Props:
      placeholder : teks petunjuk saat belum ada pilihan & saat mencari
      emptyText   : teks saat tidak ada opsi cocok
      class       : kelas lebar untuk wrapper (mis. "w-full md:w-56")
      inputClass  : kelas tambahan untuk kotak input (opsional)
      name, required, aria-label, dll diteruskan ke <select>
--}}
@props(['placeholder' => 'Cari…', 'emptyText' => 'Tidak ada hasil', 'class' => 'w-full', 'inputClass' => ''])
<span class="combo-wrap {{ $class }}" data-combobox-wrap>
    <select {{ $attributes->merge(['class' => 'input']) }}
        data-combobox
        data-placeholder="{{ $placeholder }}"
        data-empty-text="{{ $emptyText }}"
        data-input-class="{{ $inputClass }}">
        {{ $slot }}
    </select>
</span>

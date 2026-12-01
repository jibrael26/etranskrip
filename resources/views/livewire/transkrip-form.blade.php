<div
    @keydown.escape.window="closeConfirmation()"
    @print-transcript.window="window.print()"
    @critical-grades-detected.window="handleCriticalGrades($event.detail.items)"
    x-data="{
    tableOpen: true,
    showAll: true,
    confirmationOpen: false,
    confirmationTitle: '',
    confirmationMessage: '',
    pendingAction: null,
    importMessage: '',
    hasInvalidGrades: @json(count($peringatanNilai) > 0),
    reviewItems: @js($peringatanNilai),
    reviewMode: false,
    reviewConfirmed: false,
    reviewAcknowledged: @json($nilaiKritisDitinjau),
    handleCriticalGrades(items) {
        this.reviewItems = items || [];
        this.hasInvalidGrades = this.reviewItems.length > 0;
        this.reviewAcknowledged = false;

        if (this.hasInvalidGrades) {
            this.openReviewModal();
        } else {
            this.closeConfirmation();
        }
    },
    openReviewModal() {
        this.confirmationTitle = 'Peninjauan nilai wajib';
        this.confirmationMessage = 'Periksa daftar nilai kritis berikut sebelum menyimpan atau mencetak transkrip.';
        this.reviewMode = true;
        this.reviewConfirmed = false;
        this.confirmationOpen = true;
    },
    openConfirmation(title, message, action) {
        if (['save', 'print'].includes(action) && this.hasInvalidGrades && !this.reviewAcknowledged) {
            this.pendingAction = action;
            this.openReviewModal();
            return;
        }

        this.confirmationTitle = title;
        this.confirmationMessage = message;
        this.pendingAction = action;
        this.reviewMode = false;
        this.reviewConfirmed = false;
        this.confirmationOpen = true;
    },
    closeConfirmation() {
        this.confirmationOpen = false;
        this.pendingAction = null;
        this.reviewMode = false;
        this.reviewConfirmed = false;
    },
    runPendingAction(action) {
        if (action === 'save') this.$wire.simpanTranskrip();
        if (action === 'print') this.$wire.cetakTranskrip();
    },
    confirmDelete(index) {
        if (window.confirm('Hapus mata kuliah ini dari transkrip?')) {
            this.$wire.hapusMataKuliah(index);
        }
    },
    confirmAction() {
        const action = this.pendingAction;

        if (this.reviewMode) {
            if (!this.reviewConfirmed) return;

            this.$wire.konfirmasiPeninjauan().then(() => {
                this.reviewAcknowledged = true;
                const nextAction = action;
                this.closeConfirmation();
                if (nextAction) this.runPendingAction(nextAction);
            });
            return;
        }

        this.closeConfirmation();
        this.runPendingAction(action);
    },
    visibleLimit: 12,
    searchTerm: '',
    filterPaket: '',
    filterNilai: '',
    filterJenis: '',
    filterKritis: false,
    rowMatches(row) {
        const search = this.searchTerm.trim().toLowerCase();
        const name = (row.dataset.search || '').toLowerCase();
        const paket = row.dataset.paket || '';
        const nilai = row.dataset.nilai || '';
        const jenis = row.dataset.jenis || '';
        const kritis = row.dataset.kritis === 'true';

        return (!search || name.includes(search))
            && (!this.filterPaket || paket === this.filterPaket)
            && (!this.filterNilai || nilai === this.filterNilai)
            && (!this.filterJenis || jenis === this.filterJenis)
            && (!this.filterKritis || kritis);
    },
    rowVisible(row) {
        if (!this.rowMatches(row)) {
            return false;
        }

        if (this.showAll) {
            return true;
        }

        const rows = [...this.$root.querySelectorAll('tbody[data-course-body] tr')];
        return rows.filter((item) => this.rowMatches(item)).indexOf(row) < this.visibleLimit;
    },
    hasVisibleRows() {
        return [...this.$root.querySelectorAll('tbody[data-course-body] tr')]
            .some((row) => this.rowMatches(row));
    },
    resetCourseFilters() {
        this.searchTerm = '';
        this.filterPaket = '';
        this.filterNilai = '';
        this.filterJenis = '';
        this.filterKritis = false;
        this.showAll = true;
    },
    locateCriticalCourse(item) {
        this.tableOpen = true;
        this.resetCourseFilters();
        this.filterKritis = true;
        this.closeConfirmation();

        this.$nextTick(() => {
            if (item._index === undefined || item._index === null) return;

            const row = [...this.$root.querySelectorAll('tbody[data-course-body] tr')]
                .find((candidate) => candidate.dataset.index === String(item._index));

            if (row) {
                row.scrollIntoView({ behavior: 'smooth', block: 'center' });
                row.classList.add('ring-2', 'ring-inset', 'ring-red-500');
                window.setTimeout(() => row.classList.remove('ring-2', 'ring-inset', 'ring-red-500'), 2500);
            }
        });
    },
    parsePaste(e) {
        const clipboardText = e.clipboardData?.getData('text/plain')
            || e.clipboardData?.getData('text')
            || '';
        const rows = clipboardText.split(/\r?\n/);
        const validGrades = ['A', 'B', 'C', 'D', 'E'];
        const tempMataKuliah = [];
        this.importMessage = '';

        rows.forEach((row) => {
            const cols = row.split('\t').map((col) => col.trim().replace(/^\uFEFF/, '').replace(/\r$/, ''));

            if (cols.length >= 10 && cols[0].toLowerCase() !== 'no') {
                const nilaiIndex = cols.reduce((lastIndex, col, index) => {
                    return validGrades.includes(col.toUpperCase()) ? index : lastIndex;
                }, -1);
                const nilai = nilaiIndex >= 0 ? cols[nilaiIndex].toUpperCase() : '';
                const bobotIndex = nilaiIndex > 0
                    ? [...Array(nilaiIndex).keys()].reverse().find((index) => {
                        const value = Number.parseFloat(cols[index].replace(',', '.'));

                        return Number.isFinite(value) && value >= 0 && value <= 4;
                    })
                    : -1;

                tempMataKuliah.push({
                    no: cols[0].trim(),
                    nama: cols[2].trim(),
                    sks: cols[3].trim(),
                    jenis: ['W', 'P'].includes((cols[4] || '').toUpperCase()) ? cols[4].toUpperCase() : '',
                    paket: cols[5].trim(),
                    bobot: bobotIndex >= 0 ? cols[bobotIndex].replace(',', '.') : '',
                    nilai,
                });
            }
        });

        const criticalRows = tempMataKuliah.filter((item) => {
            const nilai = (item.nilai || '').trim().toUpperCase();
            const bobot = Number.parseFloat(String(item.bobot || '').replace(',', '.'));

            return (nilai === 'D' && Number.isFinite(bobot) && bobot <= 1.10)
                || (nilai === 'E' && Number.isFinite(bobot) && bobot === 0);
        }).map((item) => ({
            ...item,
            _index: tempMataKuliah.indexOf(item),
        }));

        if (tempMataKuliah.length === 0) {
            this.importMessage = 'Data tidak dikenali. Salin baris mata kuliah langsung dari Excel dengan kolom terpisah, lalu tempel kembali.';
            return;
        }

        // Tampilkan modal segera setelah parser menemukan nilai kritis.
        this.handleCriticalGrades(criticalRows);

        this.importMessage = `Mengimpor ${tempMataKuliah.length} mata kuliah...`;
        this.$wire.imporMataKuliah(tempMataKuliah).then(() => {
            this.importMessage = `${tempMataKuliah.length} mata kuliah berhasil dikonversi ke tabel.`;
        }).catch((error) => {
            console.error('Gagal mengimpor data mata kuliah.', error);
            this.importMessage = 'Impor gagal. Periksa koneksi, lalu coba tempel kembali.';
        });
    }
}">

    <div class="relative overflow-hidden bg-[#f7f9fc] py-10 sm:py-14 no-print">
        <div class="pointer-events-none absolute -right-24 -top-32 h-80 w-80 rounded-full bg-orange-100/70 blur-3xl"></div>
        <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
            <div class="mb-9 max-w-3xl">
                <span class="mb-4 inline-flex items-center gap-2 rounded-full border border-orange-200 bg-orange-50 px-3 py-1 text-[11px] font-bold uppercase tracking-[0.18em] text-[#ed6f24]">
                    <span class="h-1.5 w-1.5 rounded-full bg-[#ff862d]"></span> Administrasi Akademik
                </span>
                <h1 class="text-3xl font-black tracking-tight text-[#0d1b3e] sm:text-5xl">Buat transkrip akademik <span class="text-[#ff7627]">lebih mudah.</span></h1>
                <p class="mt-4 max-w-2xl text-sm leading-6 text-slate-500 sm:text-base">Lengkapi identitas mahasiswa, masukkan data mata kuliah, lalu cetak dokumen resmi dalam format yang siap digunakan.</p>
            </div>

            <div class="grid gap-6 lg:grid-cols-[1.55fr_1fr]">
                <section class="rounded-3xl border border-slate-200 bg-white p-5 shadow-[0_18px_50px_-25px_rgba(15,35,75,.25)] sm:p-7">
                    <div class="mb-6 flex items-start justify-between gap-4">
                        <div>
                            <p class="mb-1 text-xs font-bold uppercase tracking-[0.16em] text-[#ff7627]">Langkah 01</p>
                            <h2 class="text-xl font-extrabold text-[#0d1b3e]">Identitas mahasiswa</h2>
                        </div>
                        <span class="rounded-xl bg-orange-50 px-3 py-2 text-xs font-bold text-[#ed6f24]">Data utama</span>
                    </div>
                    <div class="grid grid-cols-1 gap-4 sm:grid-cols-2">
                        <label class="field-label">Nama Lengkap<input type="text" wire:model.live="header.nama" placeholder="Masukkan nama lengkap" class="modern-input"></label>
                        <label class="field-label">NIM<input type="text" wire:model.live="header.nim" placeholder="Nomor induk mahasiswa" class="modern-input"></label>
                        <label class="field-label">Tempat, Tanggal Lahir<input type="text" wire:model.live="header.ttl" placeholder="Contoh: Manado, 12 Mei 2002" class="modern-input"></label>
                        <label class="field-label">Nomor Ijazah/NPISN<input type="text" wire:model.live="header.no_ijazah" placeholder="Nomor ijazah" class="modern-input"></label>
                        <label class="field-label">Tanggal Lulus<input type="text" wire:model.live="header.tgl_lulus" placeholder="Tanggal lulus" class="modern-input"></label>
                        <label class="field-label">Nomor Transkrip<input type="text" wire:model.live="header.no_transkrip" placeholder="Nomor transkrip" class="modern-input"></label>
                        <label class="field-label">Nilai Komprehensif<input type="number" min="0" max="4" step="0.01" wire:model.live="komprehensif" placeholder="0.00" class="modern-input"></label>
                        <label class="field-label">Predikat Kelulusan
                            <select wire:model.live="predikat" class="modern-input">
                                <option value="">Pilih predikat kelulusan</option>
                                <option value="Pujian">Pujian</option>
                                <option value="Sangat Memuaskan">Sangat Memuaskan</option>
                                <option value="Memuaskan">Memuaskan</option>
                            </select>
                        </label>
                    </div>
                </section>

                <section class="rounded-3xl bg-[#34415f] p-5 text-white shadow-[0_18px_50px_-20px_rgba(15,35,75,.55)] sm:p-7">
                    <div class="mb-6">
                        <p class="mb-1 text-xs font-bold uppercase tracking-[0.16em] text-orange-300">Langkah 02</p>
                        <h2 class="text-xl font-extrabold">Impor data nilai</h2>
                        <p class="mt-2 text-sm leading-6 text-slate-300">Salin tabel dari Excel, lalu tempel di area berikut.</p>
                    </div>
                    <textarea @paste.prevent="parsePaste($event)" class="h-32 w-full resize-none rounded-2xl border border-white/15 bg-white/10 p-4 text-sm text-white outline-none placeholder:text-slate-400 focus:border-orange-300 focus:ring-2 focus:ring-orange-300/30" placeholder="Klik lalu tekan Ctrl + V untuk menempel data Excel..."></textarea>
                    <p x-show="importMessage" x-cloak x-text="importMessage" class="mt-2 text-xs font-bold text-orange-200" role="status" aria-live="polite"></p>
                    <p class="mt-3 text-xs leading-5 text-slate-300"><span class="font-bold text-orange-300">Tips:</span> Gunakan format kolom impor yang sama seperti template Excel aplikasi agar data terbaca dengan benar.</p>
                    <div class="mt-6 grid gap-2 sm:grid-cols-2">
                        <button type="button" @click="openConfirmation('Simpan transkrip?', 'Data transkrip akan disimpan ke dalam history Anda.', 'save')" wire:loading.attr="disabled" class="flex items-center justify-center gap-2 rounded-xl border border-white/20 bg-white/10 px-4 py-3 text-sm font-bold text-white transition hover:bg-white/20 disabled:cursor-wait disabled:opacity-60">
                            <span wire:loading.remove wire:target="simpanTranskrip">Simpan Transkrip</span>
                            <span wire:loading wire:target="simpanTranskrip">Menyimpan...</span>
                        </button>
                        <button type="button" @click="openConfirmation('Cetak transkrip?', 'Pastikan data yang tampil sudah benar sebelum mencetak dokumen. Jika ada nilai kritis, peninjauan wajib dikonfirmasi terlebih dahulu.', 'print')" class="flex items-center justify-center gap-2 rounded-xl bg-[#ff862d] px-4 py-3 text-sm font-bold text-white shadow-lg shadow-orange-900/20 transition hover:bg-[#f4771f]">
                            Cetak PDF <span aria-hidden="true">→</span>
                        </button>
                    </div>
                    @if ($savedMessage)
                        <p class="mt-3 text-center text-xs font-bold text-orange-200" role="status">{{ $savedMessage }}</p>
                    @endif
                    @if ($errors->any())
                        <p class="mt-3 text-center text-xs font-bold text-red-200" role="alert">{{ $errors->first() }}</p>
                    @endif
                </section>
            </div>

            <section class="mt-6 overflow-hidden rounded-3xl border border-slate-200 bg-white shadow-[0_18px_50px_-25px_rgba(15,35,75,.25)]">
                <div class="flex flex-col gap-4 border-b border-slate-100 px-5 py-5 sm:px-7 sm:py-6 lg:flex-row lg:items-center lg:justify-between">
                    <div class="min-w-0">
                        <p class="mb-1 text-xs font-bold uppercase tracking-[0.16em] text-[#ff7627]">Langkah 03</p>
                        <h2 class="text-xl font-extrabold text-[#0d1b3e]">Periksa & edit data mata kuliah</h2>
                        <p class="mt-1 text-sm text-slate-500">Data hasil impor dapat diperbaiki sebelum dicetak. Perubahan IPK akan dihitung otomatis.</p>
                    </div>
                    <div class="flex flex-wrap items-center gap-2 lg:justify-end">
                        <button type="button" @click.prevent="tableOpen = !tableOpen" :aria-expanded="tableOpen.toString()" aria-controls="course-review-content" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl border border-slate-200 bg-white px-4 text-sm font-bold text-[#34415f] transition hover:border-[#34415f] hover:bg-slate-50">
                            <span x-text="tableOpen ? 'Sembunyikan tabel' : 'Tampilkan tabel'"></span>
                            <span class="flex h-5 w-5 items-center justify-center rounded-md bg-slate-100 text-sm" x-text="tableOpen ? '−' : '+'"></span>
                        </button>
                        <button type="button" wire:click="tambahMataKuliah" class="inline-flex min-h-11 items-center justify-center gap-2 rounded-xl bg-[#34415f] px-4 text-sm font-bold text-white shadow-sm transition hover:bg-[#26324d]">
                            <span class="text-lg leading-none">+</span> Tambah Mata Kuliah
                        </button>
                        <label class="inline-flex min-h-11 cursor-pointer items-center gap-2 rounded-xl border px-4 text-sm font-bold transition" :class="$wire.bukaKunciMataKuliahWajib ? 'border-orange-300 bg-orange-50 text-[#ed6f24]' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'">
                            <input type="checkbox" wire:model.live="bukaKunciMataKuliahWajib" class="h-4 w-4 rounded border-slate-300 text-[#ff862d] focus:ring-[#ff862d]">
                            <span wire:key="course-lock-label">
                                <span wire:loading.remove wire:target="bukaKunciMataKuliahWajib">
                                    {{ $bukaKunciMataKuliahWajib ? 'Kunci terbuka' : 'Buka kunci mata kuliah W' }}
                                </span>
                                <span wire:loading wire:target="bukaKunciMataKuliahWajib">Memproses...</span>
                            </span>
                        </label>
                    </div>
                </div>

                @if (count($mataKuliah) > 0)
                    <div id="course-review-content" x-show="tableOpen" x-transition.opacity x-cloak>
                        <div class="grid gap-3 border-b border-slate-100 bg-slate-50/80 p-4 xl:grid-cols-[minmax(240px,1fr)_140px_140px_140px_auto] xl:items-end">
                            <label class="relative w-full min-w-0">
                                <span class="sr-only">Cari mata kuliah</span>
                                <input type="search" x-model="searchTerm" class="search-input" placeholder="Cari nama atau nomor mata kuliah..." aria-label="Cari mata kuliah">
                                <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-slate-400" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="m21 21-4.35-4.35m2.1-5.4a7.5 7.5 0 1 1-15 0 7.5 7.5 0 0 1 15 0Z"/>
                                </svg>
                                <button type="button" x-show="searchTerm" x-cloak @click="searchTerm = ''" class="absolute right-2 top-1/2 -translate-y-1/2 rounded-lg px-2 py-1 text-xs font-bold text-slate-400 hover:bg-slate-100 hover:text-slate-700" aria-label="Hapus pencarian">×</button>
                            </label>
                            <select x-model="filterPaket" class="modern-input w-full">
                                <option value="">Semua paket</option>
                                @foreach (range(1, 8) as $paket)
                                    <option value="{{ $paket }}">Paket {{ $paket }}</option>
                                @endforeach
                            </select>
                            <select x-model="filterNilai" class="modern-input w-full">
                                <option value="">Semua nilai</option>
                                @foreach (['A', 'B', 'C', 'D', 'E'] as $nilai)
                                    <option value="{{ $nilai }}">{{ $nilai }}</option>
                                @endforeach
                            </select>
                            <select x-model="filterJenis" class="modern-input w-full">
                                <option value="">Semua jenis</option>
                                <option value="W">Wajib (W)</option>
                                <option value="P">Pilihan (P)</option>
                            </select>
                            <div class="flex gap-2 xl:col-span-5">
                                <button type="button" @click="filterKritis = !filterKritis" :class="filterKritis ? 'border-red-300 bg-red-50 text-red-700' : 'border-slate-200 bg-white text-[#34415f]'" class="whitespace-nowrap rounded-xl border px-4 py-3 text-xs font-bold transition hover:border-red-300">
                                    <span x-text="filterKritis ? 'Semua nilai' : 'Nilai bermasalah'"></span>
                                    @if (count($peringatanNilai) > 0)
                                        <span class="ml-1 rounded-full bg-red-600 px-1.5 py-0.5 text-[10px] text-white">{{ count($peringatanNilai) }}</span>
                                    @endif
                                </button>
                                <button type="button" @click="showAll = !showAll" class="whitespace-nowrap rounded-xl border border-slate-200 bg-white px-4 py-3 text-xs font-bold text-[#34415f] transition hover:border-[#ff862d] hover:text-[#ed6f24]" x-text="showAll ? 'Tampilkan sebagian' : 'Tampilkan semua'"></button>
                            </div>
                        </div>
                        @if (count($peringatanNilai) > 0)
                            <div class="mx-4 mt-4 rounded-2xl border border-red-200 bg-red-50/90 px-4 py-4 text-sm text-red-900 shadow-sm" role="alert" aria-live="assertive">
                                <div class="flex items-start gap-3">
                                    <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-red-600 text-lg font-black text-white" aria-hidden="true">!</span>
                                    <div>
                                        <p class="font-black uppercase tracking-wide text-red-700">PERINGATAN KERAS: NILAI DI BAWAH C</p>
                                        <p class="mt-1 font-semibold">
                                            {{ count($peringatanNilai) }} mata kuliah wajib ditinjau sebelum transkrip dapat disimpan atau dicetak.
                                        </p>
                                        <p class="mt-1 text-xs font-medium">
                                            Kriteria: nilai D dengan bobot maksimal 1,10 atau nilai E dengan bobot 0,00.
                                        </p>
                                        <ul class="mt-2 list-inside list-disc text-xs font-bold">
                                            @foreach ($peringatanNilai as $mk)
                                                <li>
                                                    {{ $mk['nama'] ?: 'Mata kuliah tanpa nama' }} — {{ $mk['nilai'] }} ({{ number_format((float) $mk['bobot'], 2, ',', '') }})
                                                    <button type="button" @click="locateCriticalCourse({{ Illuminate\Support\Js::from($mk) }})" class="ml-2 rounded-md border border-red-200 bg-white px-2 py-1 text-[10px] font-black text-red-700 hover:bg-red-100">
                                                        Cari di tabel
                                                    </button>
                                                </li>
                                            @endforeach
                                        </ul>
                                    </div>
                                </div>
                            </div>
                        @endif
                        <div class="course-table-scroll max-h-[620px] overflow-auto rounded-b-3xl">
                        <table class="course-table w-full min-w-[1120px] text-left text-sm">
                            <thead class="sticky top-0 z-10 bg-[#34415f] text-[11px] uppercase tracking-[0.12em] text-slate-200 shadow-[0_4px_12px_rgba(15,35,75,.12)]">
                                <tr>
                                    <th class="w-14 px-4 py-3.5 text-center font-extrabold">No</th>
                                    <th class="w-24 px-3 py-3.5 font-extrabold">Kode</th>
                                    <th class="px-3 py-3.5 font-extrabold">Nama Mata Kuliah</th>
                                    <th class="w-20 px-3 py-3 font-bold">W/P</th>
                                    <th class="w-24 px-3 py-3 font-bold">SKS</th>
                                    <th class="w-28 px-3 py-3 font-bold">Paket Sem.</th>
                                    <th class="w-28 px-3 py-3 font-bold">Bobot Nilai</th>
                                    <th class="w-32 px-3 py-3 font-bold">Nilai</th>
                                    <th class="w-20 px-5 py-3 text-right font-bold">Aksi</th>
                                </tr>
                            </thead>
                            <tbody data-course-body class="divide-y divide-slate-100">
                                @foreach ($mataKuliahPeriksa as $index => $mk)
                                    <tr x-show="rowVisible($el)" x-cloak data-index="{{ $index }}" data-kritis="{{ $this->isNilaiDiBawahC($mk) ? 'true' : 'false' }}" data-search="{{ strtolower(($mk['no'] ?? '') . ' ' . ($mk['nama'] ?? '')) }}" data-paket="{{ $mk['paket'] ?? '' }}" data-nilai="{{ $mk['nilai'] ?? '' }}" data-jenis="{{ $mk['jenis'] ?? '' }}" wire:key="mata-kuliah-{{ $index }}" @class([
                                        'course-row transition duration-150',
                                        'bg-red-50 ring-2 ring-inset ring-red-300' => $this->isNilaiDiBawahC($mk),
                                        'odd:bg-white even:bg-slate-50/60' => ! $this->isNilaiDiBawahC($mk),
                                    ])>
                                        <td class="px-4 py-3.5 text-center">
                                            <span class="course-row-number">{{ $loop->iteration }}</span>
                                        </td>
                                        <td class="px-3 py-3.5">
                                            <input type="text" wire:model.live="mataKuliah.{{ $index }}.no" class="edit-input text-center" aria-label="Nomor mata kuliah">
                                        </td>
                                        <td class="px-3 py-3.5">
                                            <input type="text" wire:model.live="mataKuliah.{{ $index }}.nama" class="edit-input" placeholder="Nama mata kuliah">
                                        </td>
                                        <td class="px-3 py-3.5">
                                            @if ($bukaKunciMataKuliahWajib)
                                                <select wire:model.live="mataKuliah.{{ $index }}.jenis" class="edit-input text-center font-bold" aria-label="Kode jenis mata kuliah">
                                                    <option value="">-</option>
                                                    <option value="W">W</option>
                                                    <option value="P">P</option>
                                                </select>
                                            @else
                                                <div class="mx-auto flex h-9 w-10 items-center justify-center rounded-lg border text-xs font-black" @class([
                                                    'border-orange-200 bg-orange-50 text-[#ed6f24]' => strtoupper(trim((string) ($mk['jenis'] ?? ''))) === 'W',
                                                    'border-slate-200 bg-slate-100 text-slate-600' => strtoupper(trim((string) ($mk['jenis'] ?? ''))) !== 'W',
                                                ]) aria-label="Kode jenis mata kuliah">
                                                    {{ $mk['jenis'] ?: '-' }}
                                                </div>
                                            @endif
                                        </td>
                                        <td class="px-3 py-3.5">
                                            <input type="number" min="0" step="0.5" wire:model.live="mataKuliah.{{ $index }}.sks" class="edit-input" placeholder="0">
                                        </td>
                                        <td class="px-3 py-3.5">
                                            <input type="text" wire:model.live="mataKuliah.{{ $index }}.paket" class="edit-input" placeholder="1">
                                        </td>
                                        <td class="px-3 py-3.5">
                                            <input type="number" min="0" max="4" step="0.01" wire:model.live="mataKuliah.{{ $index }}.bobot" class="edit-input" placeholder="0.00">
                                        </td>
                                        <td class="px-3 py-3.5">
                                            <select wire:model.live="mataKuliah.{{ $index }}.nilai" class="edit-input">
                                                <option value="">Pilih nilai</option>
                                                @foreach (['A', 'B', 'C', 'D', 'E'] as $nilai)
                                                    <option value="{{ $nilai }}">{{ $nilai }}</option>
                                                @endforeach
                                            </select>
                                            @if ($this->isNilaiDiBawahC($mk))
                                                <span class="mt-1 block text-center text-[10px] font-black uppercase text-red-600">Perlu diperbaiki</span>
                                            @endif
                                        </td>
                                        <td class="px-5 py-3.5 text-right">
                                            @if (strtoupper(trim((string) ($mk['jenis'] ?? ''))) === 'W' && ! $bukaKunciMataKuliahWajib)
                                                <span class="inline-flex items-center gap-1 text-[10px] font-bold uppercase text-slate-400" title="Mata kuliah wajib tidak dapat dihapus">
                                                    <span aria-hidden="true">🔒</span> Wajib
                                                </span>
                                            @else
                                                <button type="button" @click="confirmDelete({{ $index }})" class="rounded-lg p-2 text-slate-400 transition hover:bg-red-50 hover:text-red-600" title="Hapus baris" aria-label="Hapus baris">
                                                    <svg class="h-5 w-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.8" d="M6 7h12m-9 0V5.5A1.5 1.5 0 0 1 10.5 4h3A1.5 1.5 0 0 1 15 5.5V7m-7 0 .7 12.2a1.5 1.5 0 0 0 1.5 1.3h3.6a1.5 1.5 0 0 0 1.5-1.3L16 7M10 11v6m4-6v6"/></svg>
                                                </button>
                                            @endif
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                    <div x-show="!hasVisibleRows()" x-cloak class="p-8 text-center text-sm text-slate-500">
                        Tidak ada mata kuliah yang sesuai dengan pencarian atau filter.
                    </div>
                    </div>
                    <div x-show="tableOpen" x-cloak class="grid gap-3 border-t border-slate-100 bg-slate-50/70 p-4 sm:grid-cols-2 lg:grid-cols-4 sm:p-6">
                        <div class="rounded-2xl border border-slate-200 bg-white p-4 shadow-[0_8px_24px_-16px_rgba(15,35,75,.35)]">
                            <div class="flex items-center justify-between">
                                <p class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Mata kuliah</p>
                                <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-[#fff3e8] text-sm font-black text-[#ed6f24]" aria-hidden="true">MK</span>
                            </div>
                            <p class="mt-2 text-2xl font-black text-[#0d1b3e]">{{ count($mataKuliah) }}</p>
                            <p class="mt-1 text-xs font-semibold text-slate-400">Baris dalam tabel</p>
                        </div>
                        <label class="rounded-2xl border border-slate-200 bg-white p-4 shadow-[0_8px_24px_-16px_rgba(15,35,75,.35)]">
                            <span class="flex items-center justify-between text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                Total SKS
                                <span class="normal-case tracking-normal text-slate-400">edit manual</span>
                            </span>
                            <input type="number" min="0" step="1" wire:model.live="totalSks" @disabled(!$ringkasanManual) class="summary-input mt-2" aria-label="Total SKS">
                        </label>
                        <label class="rounded-2xl border border-slate-200 bg-white p-4 shadow-[0_8px_24px_-16px_rgba(15,35,75,.35)]">
                            <span class="flex items-center justify-between text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                Total Nilai
                                <span class="normal-case tracking-normal text-slate-400">edit manual</span>
                            </span>
                            <input type="number" min="0" step="1" wire:model.live="totalBobot" @disabled(!$ringkasanManual) class="summary-input mt-2" aria-label="Total Nilai">
                        </label>
                        <label class="rounded-2xl border border-slate-200 bg-white p-4 shadow-[0_8px_24px_-16px_rgba(15,35,75,.35)]">
                            <span class="flex items-center justify-between text-[11px] font-bold uppercase tracking-wider text-slate-400">
                                IPK
                                <span class="normal-case tracking-normal text-slate-400">edit manual</span>
                            </span>
                            <input type="number" min="0" max="4,00" step="0.01" wire:model.live="ipk" @disabled(!$ringkasanManual) class="summary-input mt-2" aria-label="IPK">
                        </label>
                        <div class="flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-4 sm:col-span-2 lg:col-span-3 lg:flex-row lg:items-center">
                            <label for="ringkasan-manual" class="flex min-w-0 cursor-pointer items-center gap-3 text-xs font-semibold text-slate-600">
                                <input id="ringkasan-manual" type="checkbox" wire:model.live="ringkasanManual" class="h-4 w-4 shrink-0 rounded border-slate-300 text-[#ff862d] focus:ring-[#ff862d]">
                                <span>Aktifkan edit manual Total SKS, Total Nilai, dan IPK</span>
                            </label>
                            <span class="ml-auto rounded-full px-3 py-1.5 text-[11px] font-bold" :class="$wire.ringkasanManual ? 'bg-orange-50 text-[#ed6f24]' : 'bg-slate-100 text-slate-500'">
                                {{ $ringkasanManual ? 'Nilai manual aktif' : 'Nilai dihitung dari tabel' }}
                            </span>
                        </div>
                        <div class="flex flex-col gap-3 rounded-2xl border border-slate-200 bg-white p-4 sm:col-span-2 lg:col-span-1">
                            <label for="yudisium-manual" class="flex cursor-pointer items-center gap-3 text-xs font-semibold text-slate-600">
                                <input id="yudisium-manual" type="checkbox" wire:model.live="yudisiumManual" class="h-4 w-4 shrink-0 rounded border-slate-300 text-[#ff862d] focus:ring-[#ff862d]">
                                <span>Nilai Yudisium manual</span>
                            </label>
                            <input type="number" min="0" max="4" step="0.01" wire:model.live="nilaiYudisium" @disabled(!$yudisiumManual) class="summary-input" aria-label="Nilai Yudisium">
                            <span class="text-[11px] font-semibold text-slate-400">{{ $yudisiumManual ? 'Nilai manual aktif' : 'Nilai dihitung otomatis' }}</span>
                        </div>
                    </div>
                @else
                    <div class="p-8 text-center sm:p-12">
                        <div class="mx-auto flex h-12 w-12 items-center justify-center rounded-2xl bg-orange-50 text-2xl text-[#ff862d]">✎</div>
                        <h3 class="mt-4 font-bold text-[#0d1b3e]">Belum ada data untuk diedit</h3>
                        <p class="mt-1 text-sm text-slate-500">Impor data Excel atau tambahkan mata kuliah secara manual.</p>
                    </div>
                @endif
            </section>
        </div>
    </div>

    <div class="paper-preview flex justify-center overflow-x-auto bg-slate-100 px-4 py-8">
        <div class="paper-folio bg-white text-black leading-tight relative">

        <div class="transcript-header flex items-center border-b-[3px] border-black pb-2 mb-2">
            <div class="transcript-logo absolute left-[5mm] top-1/2 h-[24mm] w-[24mm] -translate-y-1/2">
                <img src="{{ asset('images/logo-unima.png') }}" alt="Logo Universitas Negeri Manado"
                    class="h-full w-full object-contain">
            </div>

            <div class="transcript-header-content text-center">
                <h3 class="transcript-header-ministry uppercase" style="{{ $this->styleAttribute('header', 'kementerian') }}">{{ $header['kementerian'] }}</h3>
                <h1 class="transcript-header-university uppercase" style="{{ $this->styleAttribute('header', 'universitas') }}">{{ $header['universitas'] }}</h1>
                <h2 class="transcript-header-faculty uppercase" style="{{ $this->styleAttribute('header', 'fakultas') }}">{{ $header['fakultas'] }}</h2>
                <p class="transcript-header-address" style="{{ $this->styleAttribute('header', 'alamat') }}">{{ $header['alamat'] }}</p>
            </div>
        </div>

        <div class="transcript-text mb-1 text-center">
            <h2 class="transcript-text-heading text-lg font-bold" style="{{ $this->styleAttribute('content', 'title') }}">TRANSKRIP AKADEMIK</h2>
            <div style="{{ $this->styleAttribute('content', 'document_meta') }}">
                <p>PROGRAM : SARJANA</p>
                <p class="font-bold">NOMOR TRANSKRIP : {{ $header['no_transkrip'] }}</p>
                <p class="font-bold">NOMOR IJAZAH : {{ $header['no_ijazah'] }}</p>
            </div>
        </div>

        <div class="transcript-text relative left-[15mm] mx-auto mb-2 grid w-[120mm] grid-cols-[45mm_0.75rem_1fr] gap-y-0.5 text-xs" style="{{ $this->styleAttribute('content', 'identity') }}">
            <div class="uppercase">Nama</div>
            <div class="left-0">:</div>
            <div class="uppercase">{{ $header['nama'] }}</div>


            <div class="uppercase">Tempat / Tanggal Lahir</div>
            <div class="left-0">:</div>
            <div class="uppercase">{{ $header['ttl'] }}</div>

            <div class="uppercase" >NIM</div>
            <div class="left-0">:</div>
            <div class="uppercase">{{ $header['nim'] }}</div>

            <div class="uppercase">Nama &amp; Jenjang Program Studi</div>
            <div class="left-0">:</div>
            <div class="uppercase">{{ $header['prodi'] }}</div>

            <div class="uppercase">Tanggal Lulus</div>
            <div class="left-0">:</div>
            <div class="uppercase">{{ $header['tgl_lulus'] }}</div>
        </div>

        <div class="transcript-tables flex items-stretch gap-4">
            <img
                class="transcript-table-watermark"
                src="{{ asset('images/logo-unima.png') }}"
                alt=""
                aria-hidden="true">

            <div class="transcript-column relative z-10 w-1/2">
                <table class="transcript-table h-full w-full border-collapse border border-black text-[13px]" style="{{ $this->styleAttribute('content', 'table') }}">
                    <thead>
                        <tr class="bg-gray-100 text-center" style="{{ $this->styleAttribute('content', 'table_header') }}">
                            <th class="border border-black px-1 py-1 w-6">NO</th>
                            <th class="border border-black px-1 py-1">MATAKULIAH</th>
                            <th class="border border-black px-1 py-1 w-6">SKS</th>
                            <th class="border border-black px-1 py-1 w-6">NILAI</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($semesterKiri as $semester => $mataKuliahSemester)
                            @if (count($mataKuliahSemester) > 0)
                                <tr>
                                    <td class="semester-row-cell border border-black px-1 pt-2 pb-1"></td>
                                    <td class="semester-row-cell border border-black px-1 pt-2 pb-1">SEMESTER {{ $semester }}</td>
                                    <td class="semester-row-cell border border-black px-1 pt-2 pb-1"></td>
                                    <td class="semester-row-cell border border-black px-1 pt-2 pb-1"></td>
                                </tr>
                                @foreach ($mataKuliahSemester as $mk)
                                    <tr>
                                        <td class="border border-black px-1 text-center">{{ $mk['no'] }}</td>
                                        <td class="border border-black px-1 truncate max-w-[180px]">{{ $mk['nama'] }}</td>
                                        <td class="border border-black px-1 text-center">{{ $mk['sks'] }}</td>
                                        <td class="border border-black px-1 text-center">{{ $mk['nilai'] }}</td>
                                    </tr>
                                @endforeach
                            @endif
                        @endforeach
                        @if (count($semesterLainnya) > 0)
                            <tr>
                                <td class="semester-row-cell border border-black px-1 pt-2 pb-1"></td>
                                <td class="semester-row-cell border border-black px-1 pt-2 pb-1">SEMESTER -</td>
                                <td class="semester-row-cell border border-black px-1 pt-2 pb-1"></td>
                                <td class="semester-row-cell border border-black px-1 pt-2 pb-1"></td>
                            </tr>
                        @endif
                        @foreach ($semesterLainnya as $mk)
                            <tr>
                                <td class="border border-black px-1 text-center">{{ $mk['no'] }}</td>
                                <td class="border border-black px-1 truncate max-w-[180px]">{{ $mk['nama'] }}</td>
                                <td class="border border-black px-1 text-center">{{ $mk['sks'] }}</td>
                                <td class="border border-black px-1 text-center">{{ $mk['nilai'] }}</td>
                            </tr>
                        @endforeach
                        @if (! $hasMataKuliah)
                            <tr>
                                <td colspan="4" class="border border-black p-4 text-center italic">Belum ada data</td>
                            </tr>
                        @endif
                        <tr class="ipk-summary ipk-summary-start">
                            <td rowspan="2" class="border border-black"></td>
                            <td rowspan="2" class="border border-black px-1"></td>
                            <td class="border border-black"></td>
                            <td class="border border-black"></td>
                        </tr>
                        <tr class="ipk-summary">
                            <td class="border border-black px-1"></td>
                            <td class="border border-black px-1"></td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <div class="transcript-column relative z-10 w-1/2">
                <table class="transcript-table h-full w-full border-collapse border border-black text-[12px]" style="{{ $this->styleAttribute('content', 'table') }}">
                    <thead>
                        <tr class="bg-gray-100 text-center" style="{{ $this->styleAttribute('content', 'table_header') }}">
                            <th class="border border-black px-1 py-1 w-6">NO</th>
                            <th class="border border-black px-1 py-1">MATAKULIAH</th>
                            <th class="border border-black px-1 py-1 w-6">SKS</th>
                            <th class="border border-black px-1 py-1 w-6">NILAI</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($semesterKanan as $semester => $mataKuliahSemester)
                            @if (count($mataKuliahSemester) > 0)
                                <tr>
                                    <td class="semester-row-cell border border-black px-1 pt-2 pb-1"></td>
                                    <td class="semester-row-cell border border-black px-1 pt-2 pb-1">SEMESTER {{ $semester }}</td>
                                    <td class="semester-row-cell border border-black px-1 pt-2 pb-1"></td>
                                    <td class="semester-row-cell border border-black px-1 pt-2 pb-1"></td>
                                </tr>
                                @foreach ($mataKuliahSemester as $mk)
                                    <tr>
                                        <td class="border border-black px-1 text-center">{{ $mk['no'] }}</td>
                                        <td class="border border-black px-1 truncate max-w-[180px]">{{ $mk['nama'] }}</td>
                                        <td class="border border-black px-1 text-center">{{ $mk['sks'] }}</td>
                                        <td class="border border-black px-1 text-center">{{ $mk['nilai'] }}</td>
                                    </tr>
                                @endforeach
                            @endif
                        @endforeach
                        @if (! $hasMataKuliah)
                            <tr>
                                <td colspan="4" class="border border-black p-4 text-center italic">Belum ada data</td>
                            </tr>
                        @endif
                        <tr class="ipk-summary ipk-summary-start">
                            <td rowspan="2" class="border border-black"></td>
                            <td rowspan="2" class="border border-black px-1 text-right">
                                <span class="ipk-summary-content">
                                    <span>IPK :</span>
                                    <u>Total Nilai</u>
                                    <span>=</span>
                                    <u>{{ number_format((float) $totalBobot, 0, ',', '.') }}</u>
                                    <span></span>
                                    <span class="text-center">SKS</span>
                                    <span></span>
                                    <span>{{ number_format((float) $totalSks, 0, ',', '.') }}</span>
                                </span>
                            </td>
                            <td class="border border-black"></td>
                        </tr>
                        <tr class="ipk-summary">
                            <td class="border border-black px-1 text-center">=</td>
                            <td class="border border-black px-1 text-center">{{ $ipk }}</td>

                        </tr>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="transcript-index border border-black text-center">
            <div class="font-bold">Indeks Prestasi :</div>
            <div class="transcript-index-formula" style="{{ $this->styleAttribute('content', 'formula') }}">
                <span class="transcript-index-fraction font-bold font-size= 9px; !important;">
                    <span class="font-bold"><u class="font-size= 9px; !important;">IPK (7) + Komprehensif (3)</u></span>
                    <span class="font-size= 9px; font-weight: bold !important;">10</span>
                </span>
                <span>=</span>
                <span class="transcript-index-fraction font-bold">
                    <span><u>{{ number_format((float) $ipk, 2, ',', '') }} (7) + {{ number_format((float) $komprehensif, 2, ',', '') }} (3)</u></span>
                    <span class="font-size= 9px; font-weight: bold !important;">10</span>
                </span>
                <span>=</span>
                <strong class="transcript-index-value font-bold">{{ number_format((float) $nilaiYudisium, 2, ',', '') }}</strong>
            </div>
        </div>

        <div class="mt-0 pt-0 flex text-xs">
            <div class=" pr-7">
                <div class="transcript-summary font-bold" style="{{ $this->styleAttribute('content', 'summary') }}">
                    <div class="transcript-summary-row">
                        <span>Total SKS</span>
                        <span class="transcript-summary-row-value text-center">:</span>
                        <span class="transcript-summary-row-value-text">{{ number_format((float) $totalSks, 0, ',', '.') }} SKS</span>
                    </div>
                    <div class="transcript-summary-row">
                        <span>Indeks Prestasi</span>
                        <span class="transcript-summary-row-value text-center">:</span>
                        <span class="transcript-summary-row-value-text">{{ number_format((float) $nilaiYudisium, 2, ',', '') }}</span>
                    </div>
                    <div class="transcript-summary-row">
                        <span>Predikat Kelulusan</span>
                        <span class="transcript-summary-row-value text-center">:</span>
                        <span class="transcript-summary-row-value-text">{{ $predikat }}</span>
                    </div>
                </div>
                <div class="transcript-photo w-20 h-24 border border-black flex items-center justify-center text-[10px] text-gray-500" style="{{ $this->styleAttribute('content', 'photo') }}">
                    Pas Foto<br>3 x 4
                </div>
            </div>
            <div class="transcript-sign ml-auto w-1/2 text-center relative">
                <p style="{{ $this->styleAttribute('pejabat', 'tgl_cetak') }}">Tondano, {{ $header['tgl_lulus'] }}</p>
                <p style="{{ $this->styleAttribute('pejabat', 'jabatan') }}">{{ $pejabat['jabatan'] }}</p>

                <div class="h-16"></div>

                <p style="{{ $this->styleAttribute('pejabat', 'nama') }}">{{ $pejabat['nama'] }}</p>
                <p style="{{ $this->styleAttribute('pejabat', 'nip') }}">NIP. {{ $pejabat['nip'] }}</p>
            </div>
        </div>

    </div>

    <div
        x-show="confirmationOpen"
        x-cloak
        x-transition.opacity
        class="no-print fixed inset-0 z-50 flex items-center justify-center bg-slate-950/50 p-4 backdrop-blur-sm"
        role="dialog"
        aria-modal="true"
        aria-labelledby="transcript-confirmation-title"
        @click.self="closeConfirmation()"
    >
        <div x-show="confirmationOpen" x-transition class="w-full max-w-xl overflow-hidden rounded-3xl bg-white text-slate-900 shadow-2xl">
            <div class="border-b border-red-100 bg-gradient-to-br from-red-50 via-orange-50 to-white px-6 pb-5 pt-6 sm:px-7">
                <div class="flex items-start gap-4">
                    <div class="flex h-12 w-12 shrink-0 items-center justify-center rounded-2xl bg-red-600 text-xl font-black text-white shadow-lg shadow-red-900/20" aria-hidden="true">!</div>
                    <div>
                        <p class="text-[11px] font-black uppercase tracking-[0.18em] text-red-600">Perhatian diperlukan</p>
                        <h2 id="transcript-confirmation-title" class="mt-1 text-xl font-black text-[#0d1b3e]" x-text="confirmationTitle"></h2>
                        <p class="mt-2 text-sm leading-6 text-slate-600" x-text="confirmationMessage"></p>
                    </div>
                </div>
                <div x-show="reviewMode" x-cloak class="mt-5">
                    <div class="rounded-2xl border border-red-100 bg-white/80 p-3">
                        <p class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Temuan</p>
                        <p class="mt-1 text-2xl font-black text-red-600" x-text="reviewItems.length"></p>
                    </div>
                </div>
            </div>
            <div class="px-6 py-5 sm:px-7">
                <div x-show="reviewMode" x-cloak>
                    <div class="flex items-center justify-between gap-3">
                        <p class="text-xs font-black uppercase tracking-wide text-slate-500">Daftar nilai yang perlu ditinjau</p>
                        <span class="text-[11px] font-semibold text-slate-400">Periksa sebelum lanjut</span>
                    </div>
                    <div class="mt-3 max-h-64 space-y-2 overflow-y-auto rounded-2xl border border-slate-200 bg-slate-50 p-2">
                    <template x-for="item in reviewItems" :key="item.no + '-' + item.nama + '-' + item.paket">
                        <div class="rounded-xl border border-slate-200 bg-white px-3 py-3 text-sm shadow-sm">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="truncate font-bold text-slate-800" x-text="item.nama || 'Mata kuliah tanpa nama'"></p>
                                    <p class="mt-1 text-[11px] text-slate-400" x-text="'Kode baris: ' + (item.no || '-')"></p>
                                </div>
                                <span class="shrink-0 rounded-full bg-red-100 px-2.5 py-1 text-[10px] font-black uppercase text-red-700" x-text="'Semester ' + (item.paket || '-')"></span>
                            </div>
                            <div class="mt-2 flex items-center gap-2 text-xs">
                                <span class="rounded-lg bg-red-50 px-2 py-1 font-black text-red-700" x-text="'Nilai ' + (item.nilai || '-')"></span>
                                <span class="text-slate-400">Bobot</span>
                                <strong class="text-slate-700" x-text="Number.parseFloat(item.bobot || 0).toFixed(2).replace('.', ',')"></strong>
                                <button type="button" @click="locateCriticalCourse(item)" class="ml-auto rounded-lg border border-red-200 bg-red-50 px-2 py-1 text-[10px] font-black text-red-700 hover:bg-red-100">
                                    Cari di tabel
                                </button>
                            </div>
                        </div>
                    </template>
                    </div>
                    <label class="mt-4 flex cursor-pointer items-start gap-3 rounded-2xl border border-orange-200 bg-orange-50 p-3 text-xs font-semibold leading-5 text-slate-700">
                        <input type="checkbox" x-model="reviewConfirmed" class="mt-0.5 h-4 w-4 rounded border-slate-300 text-[#ff862d] focus:ring-[#ff862d]">
                        <span>Saya sudah meninjau seluruh nilai di atas dan memahami bahwa data ini perlu diperiksa kembali.</span>
                    </label>
                </div>
                <div class="mt-6 flex flex-col-reverse gap-3 sm:flex-row sm:justify-end">
                    <button type="button" @click="closeConfirmation()" class="rounded-xl border border-slate-200 px-4 py-3 text-sm font-bold text-slate-600 transition hover:bg-slate-50" x-text="reviewMode ? 'Tinjau nanti' : 'Batal'"></button>
                    <button type="button" x-show="pendingAction || reviewMode" @click="confirmAction()" :disabled="reviewMode && !reviewConfirmed" class="rounded-xl bg-[#ff862d] px-4 py-3 text-sm font-bold text-white shadow-lg shadow-orange-900/20 transition hover:bg-[#f4771f] disabled:cursor-not-allowed disabled:opacity-50" x-text="reviewMode ? 'Konfirmasi peninjauan' : 'Ya, Lanjutkan'"></button>
                </div>
            </div>
        </div>
    </div>

</div>

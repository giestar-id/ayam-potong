<div>
    <div class="page-heading">
        <div>
            <p class="eyebrow">Workspace</p>
            <h1 class="page-title">Pengaturan</h1>
        </div>
    </div>
    <x-feedback/>

    @if(session()->has('success_biz') || session()->has('success_profile') || session()->has('success_password'))
        <div role="status" class="mb-5 rounded-xl border border-emerald-100 bg-emerald-50 px-4 py-3 text-sm text-emerald-700">
            <p class="font-semibold">{{ session('success_biz') ?? session('success_profile') ?? session('success_password') }}</p>
        </div>
    @endif

    <div class="grid items-start gap-6 lg:grid-cols-2">
        <!-- Pengaturan Identitas Usaha & Struk -->
        <section class="panel p-6">
            <span class="mb-5 flex h-10 w-10 items-center justify-center rounded-xl bg-[#eef4ff] text-brand-primary">
                <x-icon name="box"/>
            </span>
            <h2 class="text-base font-semibold">Identitas usaha & struk</h2>
            <p class="mb-6 mt-2 text-xs leading-6 text-brand-textGray">Nama dan kontak ini ditampilkan di navigasi dan struk kasir yang dicetak.</p>

            <form wire:submit="updateBusiness" class="space-y-4">
                <label class="field">
                    Nama usaha / toko *
                    <input wire:model="business_name" class="input font-semibold" required>
                </label>
                @error('business_name') <span class="text-xs text-red-600">{{ $message }}</span> @enderror

                <label class="field">
                    Nomor WhatsApp / telepon
                    <input wire:model="phone" class="input" placeholder="08xxxxxxxxxx">
                </label>

                <label class="field">
                    Alamat usaha
                    <textarea wire:model="address" rows="2" class="input" placeholder="Alamat outlet / tempat pemotongan"></textarea>
                </label>

                <label class="field">
                    Catatan footer struk kasir
                    <textarea wire:model="receipt_footer" rows="2" class="input" placeholder="Pesan terima kasih / info halal dll."></textarea>
                </label>

                <button type="submit" class="btn btn-primary w-full" wire:loading.attr="disabled">
                    <x-icon name="check"/>Simpan informasi usaha
                </button>
            </form>
        </section>

        <!-- Profil & Keamanan Akun -->
        <div class="space-y-6">
            <section class="panel p-6">
                <span class="mb-5 flex h-10 w-10 items-center justify-center rounded-xl bg-[#eef4ff] text-brand-primary">
                    <x-icon name="users"/>
                </span>
                <h2 class="text-base font-semibold">Profil pemilik</h2>
                <p class="mb-6 mt-2 text-xs leading-6 text-brand-textGray">Nama dan alamat email yang digunakan untuk masuk ke ruang kerja.</p>

                <form wire:submit="updateProfile" class="space-y-4">
                    <label class="field">
                        Nama lengkap *
                        <input wire:model="name" class="input" required>
                    </label>
                    @error('name') <span class="text-xs text-red-600">{{ $message }}</span> @enderror

                    <label class="field">
                        Alamat email *
                        <input wire:model="email" type="email" class="input" required>
                    </label>
                    @error('email') <span class="text-xs text-red-600">{{ $message }}</span> @enderror

                    <button type="submit" class="btn btn-primary w-full" wire:loading.attr="disabled">
                        <x-icon name="check"/>Simpan profil
                    </button>
                </form>
            </section>

            <section class="panel p-6">
                <span class="mb-5 flex h-10 w-10 items-center justify-center rounded-xl bg-[#eef4ff] text-brand-primary">
                    <x-icon name="settings"/>
                </span>
                <h2 class="text-base font-semibold">Ubah password</h2>
                <p class="mb-6 mt-2 text-xs leading-6 text-brand-textGray">Gunakan minimal 8 karakter untuk menjaga keamanan akses akun.</p>

                <form wire:submit="updatePassword" class="space-y-4">
                    <div x-data="{ show: false }" class="field">
                        <span>Password saat ini</span>
                        <div class="relative">
                            <input wire:model="current_password" :type="show ? 'text' : 'password'" class="input pr-10" required>
                            <button type="button" @click="show = !show" class="absolute inset-y-0 right-0 flex items-center px-3 text-slate-400 hover:text-slate-600 focus:outline-none" :aria-label="show ? 'Sembunyikan password' : 'Tampilkan password'">
                                <svg x-show="!show" xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                </svg>
                                <svg x-show="show" x-cloak xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                </svg>
                            </button>
                        </div>
                    </div>
                    @error('current_password') <span class="text-xs text-red-600">{{ $message }}</span> @enderror

                    <div x-data="{ show: false }" class="field">
                        <span>Password baru</span>
                        <div class="relative">
                            <input wire:model="new_password" :type="show ? 'text' : 'password'" class="input pr-10" minlength="8" required>
                            <button type="button" @click="show = !show" class="absolute inset-y-0 right-0 flex items-center px-3 text-slate-400 hover:text-slate-600 focus:outline-none" :aria-label="show ? 'Sembunyikan password' : 'Tampilkan password'">
                                <svg x-show="!show" xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                </svg>
                                <svg x-show="show" x-cloak xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                </svg>
                            </button>
                        </div>
                    </div>
                    @error('new_password') <span class="text-xs text-red-600">{{ $message }}</span> @enderror

                    <div x-data="{ show: false }" class="field">
                        <span>Konfirmasi password baru</span>
                        <div class="relative">
                            <input wire:model="new_password_confirmation" :type="show ? 'text' : 'password'" class="input pr-10" minlength="8" required>
                            <button type="button" @click="show = !show" class="absolute inset-y-0 right-0 flex items-center px-3 text-slate-400 hover:text-slate-600 focus:outline-none" :aria-label="show ? 'Sembunyikan password' : 'Tampilkan password'">
                                <svg x-show="!show" xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                                </svg>
                                <svg x-show="show" x-cloak xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858.908a3 3 0 114.243 4.243M9.878 9.878l4.242 4.242M9.88 9.88l-3.29-3.29m7.532 7.532l3.29 3.29M3 3l3.59 3.59m0 0A9.953 9.953 0 0112 5c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m0 0L21 21" />
                                </svg>
                            </button>
                        </div>
                    </div>

                    <button type="submit" class="btn btn-primary w-full" wire:loading.attr="disabled">
                        <x-icon name="check"/>Perbarui password
                    </button>
                </form>
            </section>
        </div>
    </div>
</div>

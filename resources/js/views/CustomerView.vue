<template>
    <div class="page-shell p-4 md:p-6 lg:p-8 max-w-4xl space-y-6">
        <!-- Header -->
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <p class="label">Customer · Pemesanan Cuci</p>
                <h1 class="text-2xl font-bold text-primary mt-1">Booking Cuci Kendaraan</h1>
                <p class="text-muted text-sm mt-1">Langsung antar kendaraan ke MotoWash tanpa perlu antre di tempat</p>
            </div>
            <div class="flex items-center gap-2">
                <span class="text-xs px-2.5 py-1 rounded-full bg-accent/10 text-accent font-semibold border border-accent/20">
                    Sistem Antrean Real-time
                </span>
            </div>
        </div>

        <!-- ERROR / INFO BANNER -->
        <div
            v-if="errorMessage"
            class="p-4 rounded-2xl bg-red-500/10 border border-red-500/30 text-red-500 text-sm flex items-center justify-between gap-3"
        >
            <div class="flex items-center gap-2">
                <span>⚠️</span>
                <span class="font-medium">{{ errorMessage }}</span>
            </div>
            <button type="button" @click="errorMessage = ''" class="text-xs font-bold hover:underline cursor-pointer">Tutup</button>
        </div>

        <!-- NOTIFIKASI KENDARAAN SELESAI DICUCI -->
        <Transition name="bounce">
            <div
                v-if="finishedBookingNotice"
                class="card p-6 bg-gradient-to-r from-emerald-500/20 via-teal-500/20 to-emerald-500/10 border-2 border-emerald-500/40 glow-cyan shadow-xl"
            >
                <div class="flex items-start gap-4">
                    <div class="w-14 h-14 rounded-2xl bg-emerald-500 text-white flex items-center justify-center text-3xl shrink-0 animate-bounce">
                        🎉
                    </div>
                    <div class="flex-1">
                        <div class="flex items-center justify-between gap-2">
                            <span class="px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-500 text-white uppercase tracking-wider">
                                Siap Diambil
                            </span>
                            <span class="text-xs font-mono text-muted">{{ finishedBookingNotice.queueNumber }}</span>
                        </div>
                        <h2 class="text-xl font-black text-emerald-400 mt-1">Kendaraan Kamu Sudah Selesai Dicuci!</h2>
                        <p class="text-sm text-primary font-medium mt-1">
                            {{ finishedBookingNotice.vehicleType === 'mobil' ? '🚗' : '🛵' }} {{ finishedBookingNotice.bikeModel }} ({{ finishedBookingNotice.platNomor }}) sudah bersih dan kinclong.
                        </p>
                        <p class="text-xs text-muted mt-1">
                            Silakan menuju ke loket penyerahan MotoWash dan tunjukkan nomor antrean <span class="font-bold text-primary">{{ finishedBookingNotice.queueNumber }}</span> untuk mengambil kendaraan.
                        </p>
                    </div>
                </div>
            </div>
        </Transition>

        <!-- BOOKING AKTIF & ALUR PEMBAYARAN QRIS / SCAN ANTRIAN -->
        <Transition name="slide-up">
            <div v-if="booking" ref="bookingSectionRef" class="space-y-4 mb-6">
                <!-- Kartu Tiket Booking -->
                <div class="card p-6 glow-cyan border border-theme">
                    <div class="flex items-center justify-between gap-3 mb-5">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-xl flex items-center justify-center bg-accent/20 text-accent font-bold text-lg">
                                {{ booking.vehicleType === 'mobil' ? '🚗' : '🛵' }}
                            </div>
                            <div>
                                <p class="font-bold text-primary">Tiket Booking Antrean</p>
                                <p class="text-xs text-muted">ID: {{ booking.queueNumber }} · {{ booking.scheduledTime }}</p>
                            </div>
                        </div>
                        <button @click="closeBookingCard" class="text-muted hover:text-primary p-1 cursor-pointer" title="Tutup">
                            <XMarkIcon class="w-5 h-5" />
                        </button>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-6 items-center">
                        <!-- Kolom Nomor Antrean & QR Code -->
                        <div class="text-center md:border-r border-theme pr-0 md:pr-4">
                            <p class="text-xs uppercase tracking-wider text-muted font-semibold">Nomor Antrean</p>
                            <div class="text-5xl font-black tabular my-1" style="color: var(--color-accent)">
                                {{ booking.queueNumber }}
                            </div>
                            <p class="text-[11px] text-muted mb-3 font-medium">
                                {{ booking.vehicleType === 'mobil' ? 'Mobil' : 'Motor' }} · {{ booking.serviceType }}
                            </p>

                            <!-- QR Code hanya bisa dibuka & diakses setelah disetujui Admin -->
                            <div v-if="booking.barcodeActive" class="inline-block">
                                <QRCodeDisplay
                                    :value="booking.qrToken || booking.qr_token || booking.queueNumber"
                                    :size="148"
                                    :show-label="true"
                                />
                                <p class="text-[10px] text-emerald-500 font-semibold mt-1 flex items-center justify-center gap-1">
                                    <span>✓</span> QR Code Aktif & Siap Diakses
                                </p>
                            </div>
                            <div
                                v-else
                                class="mx-auto w-[148px] h-[148px] bg-slate-900/90 border border-amber-500/30 rounded-2xl flex flex-col items-center justify-center p-3 text-center text-white shadow-inner"
                            >
                                <span class="text-3xl mb-1.5">🔒</span>
                                <p class="text-xs font-bold text-amber-300 leading-tight">QR Code Terkunci</p>
                                <p class="text-[10px] text-slate-300 mt-1 leading-snug">
                                    <span v-if="booking.paymentStatus === 'pending_verification'">Menunggu persetujuan Admin</span>
                                    <span v-else-if="booking.paymentStatus === 'rejected'">Bukti ditolak Admin</span>
                                    <span v-else>Bayar QRIS & upload bukti untuk membuka QR</span>
                                </p>
                            </div>
                        </div>

                        <!-- Ringkasan Order & Status -->
                        <div class="md:col-span-2 space-y-3.5">
                            <div class="p-3.5 rounded-xl bg-surface-2 grid grid-cols-2 gap-2 text-xs">
                                <div>
                                    <span class="text-muted">Kendaraan:</span>
                                    <p class="font-bold text-primary">{{ booking.bikeModel }}</p>
                                </div>
                                <div>
                                    <span class="text-muted">Nomor Plat:</span>
                                    <p class="font-mono font-bold text-primary">{{ booking.platNomor }}</p>
                                </div>
                                <div>
                                    <span class="text-muted">Jadwal Jam:</span>
                                    <p class="font-bold text-primary">{{ booking.scheduledTime }} WIB</p>
                                </div>
                                <div>
                                    <span class="text-muted">Jenis Layanan:</span>
                                    <p class="font-bold text-primary">{{ booking.serviceType }}</p>
                                </div>
                                <div>
                                    <span class="text-muted">Total Tagihan:</span>
                                    <p class="font-black text-accent text-sm">Rp {{ Number(booking.paymentAmount || 15000).toLocaleString('id-ID') }}</p>
                                </div>
                                <div>
                                    <span class="text-muted">Status Cuci:</span>
                                    <p>
                                        <span :class="statusBadgeClass(booking.status)">
                                            {{ statusLabel(booking.status) }}
                                        </span>
                                    </p>
                                </div>
                            </div>

                            <!-- Indikator Status Pembayaran & Tombol Scan Mandiri -->
                            <div class="space-y-2">
                                <div class="flex items-center gap-2 flex-wrap">
                                    <span class="text-xs text-muted">Status Pembayaran:</span>
                                    <span v-if="booking.paymentStatus === 'paid'" class="badge-done">
                                        ✓ Lunas & Terverifikasi
                                    </span>
                                    <span v-else-if="booking.paymentStatus === 'pending_verification'" class="badge-waiting">
                                        ⏳ Menunggu Verifikasi Admin
                                    </span>
                                    <span v-else-if="booking.paymentStatus === 'rejected'" class="badge-skipped">
                                        ❌ Bukti Ditolak Admin
                                    </span>
                                    <span v-else class="text-xs font-semibold text-amber-500">
                                        ⚠️ Belum Bayar
                                    </span>
                                </div>

                                <!-- Tombol Check-in / Scan Mandiri saat Tiba di Tempat (Jika Barcode Sudah Aktif) -->
                                <div v-if="booking.barcodeActive && booking.status === 'menunggu'" class="pt-2">
                                    <button
                                        type="button"
                                        @click="handleSelfCheckIn(booking)"
                                        :disabled="checkingIn"
                                        class="btn-primary w-full py-2.5 text-xs sm:text-sm flex items-center justify-center gap-2 shadow-md cursor-pointer"
                                    >
                                        <span>📷</span>
                                        <span v-if="checkingIn">Mendaftarkan Antrean...</span>
                                        <span v-else>Saya Sudah Sampai di Lokasi (Masuk Antrean Cuci)</span>
                                    </button>
                                    <p class="text-[11px] text-muted text-center mt-1">
                                        Atau tunjukkan kode <strong class="font-mono text-primary">{{ booking.queueNumber }}</strong> ke admin/scanner di lokasi MotoWash
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- ALUR PEMBAYARAN QRIS & UPLOAD BUKTI -->
                <div class="card p-6 border-2 border-theme bg-surface space-y-5">
                    <!-- Status 1: SUDAH LUNAS & DIVERIFIKASI -->
                    <div v-if="booking.paymentStatus === 'paid'" class="p-4 rounded-2xl bg-emerald-500/10 border border-emerald-500/30 flex items-center gap-4">
                        <div class="w-12 h-12 rounded-xl bg-emerald-500 text-white flex items-center justify-center text-2xl shrink-0">
                            ✓
                        </div>
                        <div class="flex-1">
                            <h3 class="font-bold text-emerald-400 text-sm sm:text-base">Pembayaran Terverifikasi & Barcode Aktif!</h3>
                            <p class="text-xs text-muted mt-0.5">
                                Bukti transfer kamu telah disetujui admin. Saat kamu tiba di MotoWash, cukup scan barcode atau sebutkan nomor antrean <span class="font-bold font-mono text-primary">{{ booking.queueNumber }}</span> ke kasir untuk mulai dicuci.
                            </p>
                        </div>
                    </div>

                    <!-- Status 2: MENUNGGU VERIFIKASI ADMIN -->
                    <div v-else-if="booking.paymentStatus === 'pending_verification'" class="p-5 rounded-2xl bg-amber-500/10 border border-amber-500/30 space-y-3">
                        <div class="flex items-start gap-3">
                            <div class="w-10 h-10 rounded-xl bg-amber-500/20 text-amber-500 flex items-center justify-center text-xl shrink-0 animate-pulse">
                                ⏳
                            </div>
                            <div class="flex-1">
                                <h3 class="font-bold text-amber-400 text-sm sm:text-base">Bukti Pembayaran Sedang Diverifikasi Admin</h3>
                                <p class="text-xs text-muted mt-1">
                                    Admin sedang memeriksa kecocokan transfer kamu. Setelah disetujui, barcode antrean akan otomatis aktif dan bisa dipakai untuk scan antrean.
                                </p>
                            </div>
                        </div>
                        <div v-if="booking.paymentProof" class="mt-2 pt-2 border-t border-amber-500/20 flex items-center gap-3">
                            <span class="text-xs text-muted">Bukti yang diunggah:</span>
                            <a :href="booking.paymentProof" target="_blank" class="text-xs font-semibold text-accent hover:underline flex items-center gap-1">
                                <span>📄 Lihat Gambar Bukti</span>
                            </a>
                        </div>
                    </div>

                    <!-- Status 3: BUKTI DITOLAK (TIDAK VALID) -->
                    <div v-else-if="booking.paymentStatus === 'rejected'" class="p-5 rounded-2xl bg-red-500/10 border border-red-500/30 space-y-3">
                        <div class="flex items-start gap-3">
                            <div class="w-10 h-10 rounded-xl bg-red-500/20 text-red-500 flex items-center justify-center text-xl shrink-0">
                                ✕
                            </div>
                            <div class="flex-1">
                                <h3 class="font-bold text-red-400 text-sm sm:text-base">Bukti Pembayaran Ditolak (Tidak Valid)</h3>
                                <p class="text-xs text-muted mt-1">
                                    Alasan: <strong class="text-red-300">{{ booking.paymentRejectionReason || 'Bukti transfer tidak terbaca atau nominal tidak sesuai.' }}</strong>
                                </p>
                                <p class="text-xs text-muted mt-0.5">
                                    Barcode tidak aktif dan tidak dapat masuk ke antrean. Silakan upload ulang bukti pembayaran yang benar di bawah ini.
                                </p>
                            </div>
                        </div>
                    </div>

                    <!-- Form QRIS & Upload Bukti (Jika belum lunas atau jika ditolak) -->
                    <div v-if="booking.paymentStatus !== 'paid'" class="space-y-5">
                        <div class="border-b border-theme pb-3">
                            <h2 class="text-base font-bold text-primary flex items-center gap-2">
                                <span>📱</span> Bayar via QRISku & Upload Bukti
                            </h2>
                            <p class="text-xs text-muted mt-0.5">Scan kode QRIS di bawah ini dengan m-banking/e-wallet, lalu upload foto bukti transfernya</p>
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-6 items-center">
                            <!-- Kolom QRISku -->
                            <div class="flex flex-col items-center text-center p-4 rounded-2xl bg-surface-2 border border-theme">
                                <div class="bg-white p-3.5 rounded-2xl shadow-md border border-slate-200">
                                    <div class="flex items-center justify-between mb-1 px-1">
                                        <span class="text-[10px] font-black text-slate-800 tracking-wider">QRISKU</span>
                                        <span class="text-[9px] font-bold text-slate-500">MOTOWASH</span>
                                    </div>
                                    <!-- Dynamic QRIS code -->
                                    <QRCodeDisplay
                                        :value="generateQrisPayload(booking)"
                                        :size="160"
                                        :show-label="false"
                                    />
                                    <div class="mt-1 pt-1 border-t border-slate-100 flex items-center justify-between text-[9px] text-slate-500 font-mono">
                                        <span>NMID: ID1099238841</span>
                                        <span>A.N MOTOWASH</span>
                                    </div>
                                </div>
                                <div class="mt-3">
                                    <span class="text-xs text-muted">Nominal Pas:</span>
                                    <p class="text-lg font-black text-accent">
                                        Rp {{ Number(booking.paymentAmount || 15000).toLocaleString('id-ID') }}
                                    </p>
                                </div>
                            </div>

                            <!-- Kolom Upload Bukti Pembayaran -->
                            <div class="space-y-4">
                                <div>
                                    <label class="block text-xs font-semibold text-primary mb-1">
                                        Upload Bukti Transfer / Pembayaran *
                                    </label>
                                    <p class="text-[11px] text-muted mb-2">Screenshot resi m-banking (BCA, Mandiri, BRI) atau e-wallet (GoPay, OVO, Dana)</p>
                                    
                                    <input
                                        type="file"
                                        accept="image/*"
                                        @change="handleProofFileChange"
                                        class="input-field text-xs file:mr-3 file:py-1 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-accent file:text-white hover:file:opacity-90"
                                    />
                                </div>

                                <!-- Image Preview jika ada -->
                                <div v-if="proofPreview" class="relative inline-block border border-theme rounded-xl overflow-hidden max-h-40">
                                    <img :src="proofPreview" alt="Preview Bukti" class="max-h-40 object-contain rounded-xl" />
                                    <button
                                        type="button"
                                        @click="proofPreview = null; proofFile = null"
                                        class="absolute top-1 right-1 bg-black/70 text-white rounded-full p-1 text-xs"
                                        title="Hapus"
                                    >
                                        ✕
                                    </button>
                                </div>

                                <button
                                    type="button"
                                    @click="submitProof"
                                    :disabled="uploadingProof || !proofPreview"
                                    class="btn-primary w-full py-2.5 text-xs sm:text-sm flex items-center justify-center gap-2 cursor-pointer disabled:opacity-50"
                                >
                                    <span v-if="uploadingProof" class="flex items-center gap-1.5">
                                        <svg class="w-4 h-4 animate-spin" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"/><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4z"/></svg>
                                        Mengunggah Bukti...
                                    </span>
                                    <span v-else>
                                        📤 Kirim Bukti Pembayaran ke Admin
                                    </span>
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </Transition>

        <!-- FORM BOOKING BARU -->
        <div class="card p-6 shadow-sm border border-theme">
            <h2 class="text-lg font-bold text-primary mb-4 flex items-center gap-2">
                <span>📝</span> Formulir Booking Antrean
            </h2>

            <form @submit.prevent="handleSubmit" class="space-y-6">
                <!-- 1. PILIH KENDARAAN (MOTOR / MOBIL) -->
                <div>
                    <p class="label mb-2">1. Pilih Tipe Kendaraan *</p>
                    <div class="grid grid-cols-2 gap-3">
                        <button
                            type="button"
                            @click="form.vehicleType = 'motor'"
                            class="p-4 rounded-2xl border-2 text-left transition-all cursor-pointer flex items-center gap-3"
                            :class="form.vehicleType === 'motor'
                                ? 'border-accent bg-accent/10 glow-cyan'
                                : 'border-theme bg-surface-2 hover:border-accent/40'"
                        >
                            <span class="text-3xl">🛵</span>
                            <div>
                                <p class="font-bold text-sm text-primary">Sepeda Motor</p>
                                <p class="text-xs text-muted">Mulai Rp 15.000</p>
                            </div>
                        </button>

                        <button
                            type="button"
                            @click="form.vehicleType = 'mobil'"
                            class="p-4 rounded-2xl border-2 text-left transition-all cursor-pointer flex items-center gap-3"
                            :class="form.vehicleType === 'mobil'
                                ? 'border-accent bg-accent/10 glow-cyan'
                                : 'border-theme bg-surface-2 hover:border-accent/40'"
                        >
                            <span class="text-3xl">🚗</span>
                            <div>
                                <p class="font-bold text-sm text-primary">Mobil</p>
                                <p class="text-xs text-muted">Mulai Rp 40.000</p>
                            </div>
                        </button>
                    </div>
                </div>

                <!-- 2. PILIH LAYANAN CUCI -->
                <div>
                    <p class="label mb-2">2. Pilih Jenis Layanan Cuci *</p>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                        <button
                            v-for="svc in currentServices"
                            :key="svc.key"
                            type="button"
                            @click="form.serviceType = svc.key"
                            class="p-4 rounded-xl border-2 text-left transition-all cursor-pointer"
                            :class="form.serviceType === svc.key
                                ? 'border-accent bg-accent/10 glow-cyan'
                                : 'border-theme bg-surface-2 hover:border-accent/40'"
                        >
                            <div class="flex items-center justify-between mb-1">
                                <span class="text-2xl">{{ svc.emoji }}</span>
                                <span class="font-black text-accent text-sm">{{ svc.price }}</span>
                            </div>
                            <p class="font-bold text-sm text-primary">{{ svc.name }}</p>
                            <p class="text-[11px] text-muted mt-1 leading-snug">{{ svc.desc }}</p>
                        </button>
                    </div>
                </div>

                <!-- 3. DATA KENDARAAN & JAM -->
                <div>
                    <p class="label mb-2">3. Informasi Kendaraan & Jam Kedatangan *</p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label class="block text-xs font-medium text-muted mb-1.5">
                                Nama / Model {{ form.vehicleType === 'mobil' ? 'Mobil' : 'Motor' }} *
                            </label>
                            <input
                                v-model="form.bikeModel"
                                type="text"
                                class="input-field"
                                :placeholder="form.vehicleType === 'mobil' ? 'Contoh: Toyota Avanza / Honda Brio' : 'Contoh: Honda Vario 125 / NMAX'"
                                required
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-muted mb-1.5">Nomor Plat Polisi *</label>
                            <input
                                v-model="form.platNomor"
                                type="text"
                                class="input-field font-mono uppercase"
                                placeholder="Contoh: AB 1234 XY"
                                required
                            />
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-muted mb-1.5">Jadwal Jam Kedatangan *</label>
                            <select v-model="form.scheduledTime" class="input-field" required>
                                <option value="" disabled>Pilih Jam Cuci</option>
                                <option v-for="time in timeSlots" :key="time" :value="time">
                                    {{ time }} WIB
                                </option>
                            </select>
                            <p class="text-[11px] text-muted mt-1">Langsung bawa kendaraan ke MotoWash pada jam yang dipilih</p>
                        </div>

                        <div>
                            <label class="block text-xs font-medium text-muted mb-1.5">Catatan Tambahan (Opsional)</label>
                            <input
                                v-model="form.notes"
                                type="text"
                                class="input-field"
                                placeholder="Contoh: Fokus bersihkan area velg / noda mesin"
                            />
                        </div>
                    </div>
                </div>

                <!-- Total & Submit Button -->
                <div class="pt-4 border-t border-theme flex flex-col sm:flex-row sm:items-center justify-between gap-4">
                    <div>
                        <span class="text-xs text-muted">Total Pembayaran:</span>
                        <p class="text-2xl font-black text-accent">{{ currentSelectedPrice }}</p>
                    </div>
                    <button
                        type="submit"
                        :disabled="submitting"
                        class="btn-primary px-8 py-3 text-sm flex items-center justify-center gap-2 cursor-pointer"
                    >
                        <span v-if="submitting">Membuat Tiket...</span>
                        <span v-else>🛵 Booking & Buka QRIS Pembayaran →</span>
                    </button>
                </div>
            </form>
        </div>

        <!-- RIWAYAT BOOKING SAYA -->
        <section class="card overflow-hidden">
            <div class="p-5 border-b border-theme flex items-center justify-between">
                <div>
                    <h2 class="font-bold text-primary text-base">Riwayat Antrean Saya</h2>
                    <p class="text-xs text-muted mt-0.5">Pantau status verifikasi pembayaran dan progress cuci</p>
                </div>
                <span class="text-xs font-semibold text-accent">{{ store.myBookings.length }} pesanan</span>
            </div>

            <div v-if="store.myBookings.length" class="divide-y divide-theme">
                <div
                    v-for="item in store.myBookings"
                    :key="item.id"
                    class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-surface-2 transition-colors cursor-pointer"
                    @click="selectBooking(item)"
                >
                    <div class="flex items-center gap-3">
                        <span class="font-black text-lg text-accent font-mono">{{ item.queueNumber }}</span>
                        <div>
                            <p class="text-sm font-semibold text-primary">
                                {{ item.vehicleType === 'mobil' ? '🚗' : '🛵' }} {{ item.bikeModel }} · <span class="font-mono text-xs">{{ item.platNomor }}</span>
                            </p>
                            <p class="text-xs text-muted">
                                {{ item.serviceType }} · Jam {{ item.scheduledTime }} WIB
                            </p>
                        </div>
                    </div>

                    <div class="flex items-center gap-3 self-end sm:self-center">
                        <!-- Status Pembayaran -->
                        <span v-if="item.paymentStatus === 'paid'" class="text-xs font-bold text-emerald-500 bg-emerald-500/10 px-2 py-0.5 rounded-full border border-emerald-500/20">
                            ✓ Lunas
                        </span>
                        <span v-else-if="item.paymentStatus === 'pending_verification'" class="text-xs font-semibold text-amber-500 bg-amber-500/10 px-2 py-0.5 rounded-full border border-amber-500/20">
                            ⏳ Verifikasi Bukti
                        </span>
                        <span v-else-if="item.paymentStatus === 'rejected'" class="text-xs font-semibold text-red-500 bg-red-500/10 px-2 py-0.5 rounded-full border border-red-500/20">
                            ❌ Ditolak
                        </span>
                        <span v-else class="text-xs text-muted">
                            Belum Bayar
                        </span>

                        <!-- Status Cuci -->
                        <span :class="statusBadgeClass(item.status)">
                            {{ statusLabel(item.status) }}
                        </span>
                    </div>
                </div>
            </div>
            <p v-else class="p-6 text-sm text-center text-muted">Belum ada riwayat booking.</p>
        </section>
    </div>
</template>

<script setup>
import { ref, reactive, computed, onMounted, onUnmounted, nextTick } from 'vue';
import { useAppStore } from '@/stores/app';
import { CheckCircleIcon, XMarkIcon } from '@heroicons/vue/24/outline';
import QRCodeDisplay from '@/components/QRCodeDisplay.vue';

const store = useAppStore();
const selectedBookingId = ref(null);
const fallbackBooking = ref(null);
const bookingSectionRef = ref(null);
const submitting = ref(false);
const checkingIn = ref(false);
const errorMessage = ref('');

const proofFile = ref(null);
const proofPreview = ref(null);
const uploadingProof = ref(false);
let pollTimer = null;

const booking = computed(() => {
    if (!selectedBookingId.value) return fallbackBooking.value;
    return store.myBookings.find(b => b.id === selectedBookingId.value) || fallbackBooking.value;
});

onMounted(async () => {
    await store.fetchTasks();
    if (!selectedBookingId.value && store.myQueue) {
        selectedBookingId.value = store.myQueue.id;
    }
    pollTimer = setInterval(() => {
        store.fetchTasks();
    }, 4000);
});

onUnmounted(() => {
    if (pollTimer) clearInterval(pollTimer);
});

function closeBookingCard() {
    selectedBookingId.value = null;
    fallbackBooking.value = null;
}

async function selectBooking(item) {
    fallbackBooking.value = item;
    selectedBookingId.value = item.id;
    proofPreview.value = null;
    proofFile.value = null;
    errorMessage.value = '';
    await nextTick();
    bookingSectionRef.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
}

// Deteksi jika ada kendaraan customer yang berstatus 'selesai'
const finishedBookingNotice = computed(() => {
    return store.myBookings.find(b => b.status === 'selesai') || null;
});

const timeSlots = [
    '08:00', '08:30', '09:00', '09:30', '10:00', '10:30',
    '11:00', '11:30', '12:00', '13:00', '13:30', '14:00',
    '14:30', '15:00', '15:30', '16:00', '16:30', '17:00',
];

const motorServices = [
    { key: 'Cuci Biasa', name: 'Cuci Motor Biasa', emoji: '🚿', desc: 'Cuci bodi & kolong bersih, 15 menit', price: 'Rp 15.000', amount: 15000 },
    { key: 'Steam', name: 'Cuci Steam Motor', emoji: '💨', desc: 'Cuci steam uap panas pembersih mesin & sela, 20 menit', price: 'Rp 25.000', amount: 25000 },
    { key: 'Detailing', name: 'Detailing Motor', emoji: '✨', desc: 'Pembersihan mendalam, kerak & poles kilap, 45 menit', price: 'Rp 50.000', amount: 50000 },
];

const carServices = [
    { key: 'Cuci Biasa', name: 'Cuci Mobil Biasa', emoji: '🚿', desc: 'Cuci eksterior & semprot kolong, 25 menit', price: 'Rp 40.000', amount: 40000 },
    { key: 'Steam', name: 'Cuci Steam Mobil', emoji: '💨', desc: 'Steam suhu tinggi bodi, kolong & ruang mesin, 35 menit', price: 'Rp 60.000', amount: 60000 },
    { key: 'Detailing', name: 'Detailing Mobil', emoji: '✨', desc: 'Deep cleaning interior, eksterior & paint protection, 90 menit', price: 'Rp 120.000', amount: 120000 },
];

const form = reactive({
    vehicleType: 'motor',
    bikeModel: '',
    platNomor: '',
    scheduledTime: '09:00',
    serviceType: 'Cuci Biasa',
    notes: '',
});

const currentServices = computed(() => {
    return form.vehicleType === 'mobil' ? carServices : motorServices;
});

const currentSelectedPrice = computed(() => {
    const list = currentServices.value;
    return list.find(s => s.key === form.serviceType)?.price || 'Rp 15.000';
});

function statusBadgeClass(status) {
    return {
        menunggu: 'badge-waiting',
        proses: 'badge-process',
        selesai: 'badge-done',
        dilewati: 'badge-skipped',
    }[status] || 'badge-waiting';
}

function statusLabel(status) {
    return {
        menunggu: 'Menunggu',
        proses: 'Sedang Dicuci',
        selesai: 'Selesai & Siap Diambil',
        dilewati: 'Dilewati',
    }[status] || status;
}

function generateQrisPayload(b) {
    if (!b) return '00020101021226580016ID.CO.MOTOWASH.PAY5204541153033605405150005802ID5913MOTOWASH ID6010YOGYAKARTA6304';
    const amount = b.paymentAmount || 15000;
    const qNum = b.queueNumber || 'C-01';
    return `00020101021226580016ID.CO.MOTOWASH.PAY011893600999${qNum}520454115303360540${amount.toString().length}${amount}5802ID5913MOTOWASH ID6010YOGYAKARTA62190115${qNum}-MOTOWASH6304`;
}

async function handleSubmit() {
    if (!form.bikeModel.trim() || !form.platNomor.trim() || !form.scheduledTime) return;

    errorMessage.value = '';
    submitting.value = true;
    try {
        const created = await store.createBooking({
            vehicleType: form.vehicleType,
            bikeModel: form.bikeModel.trim(),
            platNomor: form.platNomor.trim().toUpperCase(),
            scheduledTime: form.scheduledTime,
            serviceType: form.serviceType,
            notes: form.notes.trim() || null,
        });

        if (created) {
            fallbackBooking.value = created;
            selectedBookingId.value = created.id;
            proofPreview.value = null;
            proofFile.value = null;
            await nextTick();
            bookingSectionRef.value?.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    } catch (err) {
        const apiMsg = err.response?.data?.message || err.message || 'Gagal membuat booking. Silakan coba lagi.';
        errorMessage.value = apiMsg;
        console.error('Gagal booking:', err);
    } finally {
        submitting.value = false;
    }
}

function handleProofFileChange(event) {
    const file = event.target.files?.[0];
    if (!file) return;
    proofFile.value = file;
    const reader = new FileReader();
    reader.onload = e => {
        proofPreview.value = e.target.result;
    };
    reader.readAsDataURL(file);
}

async function submitProof() {
    if (!booking.value?.id || (!proofFile.value && !proofPreview.value)) return;

    errorMessage.value = '';
    uploadingProof.value = true;
    try {
        const updated = await store.uploadPaymentProof(booking.value.id, proofFile.value || proofPreview.value);
        if (updated) {
            fallbackBooking.value = { ...booking.value, ...updated };
            selectedBookingId.value = updated.id;
            proofPreview.value = null;
            proofFile.value = null;
        }
    } catch (err) {
        const apiMsg = err.response?.data?.message || err.message || 'Gagal mengunggah bukti pembayaran.';
        errorMessage.value = apiMsg;
        console.error('Gagal upload bukti bayar:', err);
    } finally {
        uploadingProof.value = false;
    }
}

async function handleSelfCheckIn(b) {
    if (!b?.queueNumber) return;
    errorMessage.value = '';
    checkingIn.value = true;
    try {
        const res = await store.checkInQueue(b.queueNumber);
        if (res.success && res.booking) {
            fallbackBooking.value = { ...booking.value, ...res.booking };
            selectedBookingId.value = res.booking.id;
            alert(res.message);
        } else {
            alert(res.message || 'Check-in gagal');
        }
    } catch (err) {
        alert('Check-in gagal.');
    } finally {
        checkingIn.value = false;
    }
}
</script>

<style scoped>
.slide-up-enter-active, .slide-up-leave-active { transition: all 0.3s ease; }
.slide-up-enter-from, .slide-up-leave-to { opacity: 0; transform: translateY(20px); }
.bounce-enter-active { animation: bounceIn 0.4s; }
.bounce-leave-active { animation: bounceIn 0.3s reverse; }
@keyframes bounceIn {
    0% { transform: scale(0.9); opacity: 0; }
    70% { transform: scale(1.02); }
    100% { transform: scale(1); opacity: 1; }
}
</style>

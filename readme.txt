=== Paper.id Payment Gateway for WooCommerce ===
Contributors: joe
Tags: woocommerce, payment gateway, paper.id, credit card, qris, indonesia
Requires at least: 5.0
Tested up to: 6.5
Requires PHP: 7.4
Stable tag: 1.1.8
License: GPLv2 or later

Integrasi resmi & mudah untuk menerima pembayaran Kartu Kredit, QRIS, Virtual Account, dan E-Wallet melalui Paper.id di toko WooCommerce Anda.

== Description ==

Plugin ini mengintegrasikan layanan **Paper.id Open API** ke dalam WooCommerce. Dengan plugin ini, toko online Anda dapat secara otomatis memproses dan mengonfirmasi pembayaran dari pelanggan.

= Fitur Utama =
* **Dukungan Kartu Kredit**: Terima Visa, Mastercard, dan JCB via Paper.id.
* **Metode Pembayaran Lengkap**: QRIS, Virtual Account (BCA, Mandiri, BRI, BNI, Permata, dll), dan E-Wallet.
* **Konfirmasi Otomatis (Webhook)**: Status pesanan di WooCommerce akan terupdate secara real-time saat pembayaran berhasil.
* **Dukungan Sandbox & Live**: Uji coba integrasi di lingkungan Sandbox sebelum masuk ke Production.
* **Logging Detail**: Memudahkan troubleshooting dan pemantauan transaksi.

== Installation ==

1. Unduh file `.zip` plugin atau salin folder `paper_plugin` ke `/wp-content/plugins/`.
2. Masuk ke Dashboard WordPress > **Plugins** > **Add New** > **Upload Plugin**.
3. Aktifkan **Paper.id Payment Gateway for WooCommerce**.
4. Buka **WooCommerce** > **Settings** > **Payments** > **Paper.id Payment Gateway**.
5. Salin **Callback / Webhook URL** yang tertera dan mendaftarkannya pada dashboard Paper.id (**Settings > API Dashboard**).
6. Masukkan **Client ID** dan **Client Secret** Anda dari Paper.id.
7. Simpan perubahan.

== Changelog ==

= 1.1.8 =
* URL logo checkout membawa ?ver=<versi plugin>, supaya browser tidak terus memakai logo lama dari cache.

= 1.1.7 =
* Hapus paper-icon.svg (gambar tiruan logo, tidak dipakai).

= 1.1.6 =
* Logo checkout diganti logo resmi Paper.id (dari paper.id) dengan tinggi tetap 36px.

= 1.1.5 =
* Callback lunas menyimpan kanal pembayaran yang dipakai pembeli (QRIS, VA + bank, kartu kredit, e-wallet, mitra digital) di meta pesanan _paper_id_payment_method, _paper_id_payment_channel dan _paper_id_payment_channel_label, dan menuliskannya di catatan pesanan.

= 1.1.4 =
* Callback "Payment In": baca status dari payment_info, nomor pesanan dari additional_info.invoices, dan nominal dari grand_amount.
* Log debug tidak lagi menulis Client ID dan Client Secret.

= 1.1.3 =
* Callback "Invoice Paid": baca nomor, status, dan nominal dari objek invoice.
* Nominal invoice yang tidak sama dengan total pesanan membuat pesanan on-hold, bukan lunas.
* Log membedakan header token yang tidak dikirim dan yang tidak cocok.

= 1.1.2 =
* Keamanan: callback wajib membawa header X-Paperid-Token yang cocok dengan Callback Token di pengaturan.
* Callback tanpa status pembayaran yang jelas tidak lagi dianggap lunas.
* Callback hanya mengubah pesanan yang memakai metode Paper.id.

= 1.0.9 =
* Penambahan pengaturan Notifikasi WhatsApp & Email resmi Paper.id di WooCommerce Settings.
* Logika pintar pengiriman notifikasi otomatis berdasarkan input email & nomor HP pelanggan.

= 1.0.8 =
* Integrasi resmi endpoint Paper.id Open API /api/v1/store-invoice.
* Perbaikan bug redirect invoice antar-customer dan peningkatan keamanan transaksi.
* Peningkatan error handling dan logging di WooCommerce Status Logs.

= 1.0.0 =
* Rilis versi perdana plugin Paper.id Payment Gateway untuk WooCommerce.

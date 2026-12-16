# Arsip SK Dosen

Aplikasi internal program studi untuk menyimpan SK penugasan, membagikan salinan, mencatat pelaksanaan, dan memeriksa laporan kinerja dosen. Aplikasi memakai PHP native, PDO MySQL, formulir HTML, dan CSS Tailwind lokal. Peramban dapat menjalankan semua alur dengan JavaScript dinonaktifkan.

## Buka web di komputer ini

1. Buka **Laragon** dan klik **Start All** untuk menjalankan Apache dan MySQL.
2. Buka [proyekakhir-skarsip.test](http://proyekakhir-skarsip.test/). Jika nama `.test` belum dikenali, gunakan [localhost/proyekakhir-skarsip/public/](http://localhost/proyekakhir-skarsip/public/).
3. Masuk dengan salah satu pengguna demo berikut. Kata sandi aplikasi untuk semua akun demo adalah **`DemoArsip123!`**.

| Nama pengguna | Coba alur ini |
| --- | --- |
| `pengelola` | Arsip SK, distribusi, referensi, jadwal, koreksi, penunjukan pemeriksa, dan rekap prodi |
| `rina` | Tugas Sistem Basis Data, pertemuan, bukti, dan draf laporan untuk semester demo |
| `budi` | Tugas mengajar pada slot yang sama dengan Rina |
| `tika` | Salinan `DEMO/01` dan koreksi arsip. Semester demo menampilkan nol penugasan untuk Tika. |
| `nadia` | Pemeriksaan Saya setelah ditunjuk pengelola |
| `dimas` | Contoh akun nonaktif |

Basis data `arsip_sk`, pengguna MySQL khusus, konfigurasi privat, dan berkas fiktif sudah disiapkan di instalasi lokal ini. Bagian pemasangan berikut dipakai ketika proyek dipindah ke komputer lain atau saat menyiapkan basis data kosong.

## Pemasangan baru di Laragon

1. Tempatkan proyek di `C:\laragon\www\proyekakhir-skarsip`. Jalankan Apache dan MySQL. Target PRD adalah PHP 8.3 atau lebih baru yang kompatibel dan MySQL 8.4. Laragon pada komputer ini menjalankan Apache 2.4.54, PHP 8.1.10, dan MySQL 8.0.30. Pengujian tambahan memakai PHP 8.3.36 dan MySQL 8.4.13.1 pada salinan terisolasi. Cara menambahkan versi ada di panduan Laragon. [Laragon Operations](https://laragon.org/docs/operations)
2. Buka [phpMyAdmin lokal](http://localhost/phpmyadmin/) memakai akun administrasi MySQL. Buat basis data `arsip_sk` dengan kolasi `utf8mb4_0900_ai_ci`. Pilih basis data itu, buka **Import**, lalu impor `database/schema.sql` dan `database/seed.sql` secara berurutan. Gunakan skema kosong untuk impor baru.
3. Di tab **SQL**, jalankan perintah berikut dengan kata sandi MySQL yang Anda tentukan. Kata sandi ini dipakai oleh PDO.

   ```sql
   CREATE USER 'arsip_web'@'127.0.0.1' IDENTIFIED BY 'GANTI_DENGAN_SANDI_MYSQL';
   GRANT SELECT, INSERT, UPDATE, DELETE ON arsip_sk.* TO 'arsip_web'@'127.0.0.1';
   ```

4. Dari **Laragon → Terminal**, masuk ke folder proyek dan siapkan konfigurasi serta berkas demo. Jika memakai PowerShell biasa dan `php` belum masuk PATH, gunakan Terminal Laragon atau panggil `php.exe` dari versi yang dipilih di `C:\laragon\bin\php`.

   ```powershell
   cd C:\laragon\www\proyekakhir-skarsip
   Copy-Item config\example.php config\local.php
   notepad config\local.php
   php database\pasang-berkas-demo.php
   php tools\periksa-storage.php
   ```

   Masukkan kata sandi MySQL dari langkah 3 ke `config/local.php`. Biarkan file ini di komputer lokal. Beri proses PHP izin tulis pada `storage/`. Aktifkan `pdo_mysql`, `fileinfo`, dan `mbstring` di `php.ini`. Gunakan `upload_max_filesize = 5M` dan `post_max_size = 8M` atau lebih besar, lalu muat ulang PHP melalui Laragon.

5. Untuk memasang virtual host sesuai PRD, arahkan `DocumentRoot` ke `public` dengan konfigurasi di bawah. Simpan sebagai `proyekakhir-skarsip.test.conf` di `C:\laragon\etc\apache2\sites-enabled`. Jika Laragon sudah membuat `auto.proyekakhir-skarsip.test.conf`, pindahkan isinya ke nama tanpa `auto.` dan gunakan hanya satu konfigurasi untuk nama host tersebut. Klik **Reload** dan pastikan nama host mengarah ke `127.0.0.1`. Alamat `localhost` pada bagian sebelumnya juga tersedia pada konfigurasi standar Laragon. [Laragon Pretty URLs](https://laragon.org/docs/pretty-urls)

   ```apache
   <VirtualHost *:80>
       ServerName proyekakhir-skarsip.test
       DocumentRoot "C:/laragon/www/proyekakhir-skarsip/public"
       <Directory "C:/laragon/www/proyekakhir-skarsip/public">
           AllowOverride All
           Require all granted
       </Directory>
   </VirtualHost>
   ```

### Kompilasi CSS setelah mengubah tampilan

`public/assets/app.css` sudah dikompilasi dan siap dipakai. Tailwind CLI Windows berada di `tools/tailwindcss.exe` pada komputer ini. Untuk salinan proyek yang belum memiliki executable, jalankan pemasang lalu kompilasi. Pemasang mengambil Tailwind v4.3.5 sesuai arsitektur Windows. [Tailwind CLI](https://tailwindcss.com/docs/installation/tailwind-cli)

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\tools\pasang-tailwind.ps1
.\tools\tailwindcss.exe -i .\resources\css\app.css -o .\public\assets\app.css --minify
```

## Demo DEMO/01

1. Masuk sebagai `pengelola`. Di **Arsip SK**, cari `DEMO/01` dan buka detail. Surat ini berisi dua versi pindai, dua penugasan pengampu, dan distribusi ke Tika. Untuk mencoba membuat surat dari awal, pilih **Tambah SK** dan unggah PDF hingga 5 MiB dengan nomor surat baru.
2. Masuk sebagai `rina`. Pada **Tugas Saya**, pilih **Ganjil 2026/2027**, isi **Basis Data**, dan klik **Terapkan**. Klik **Detail** pada hasil tunggal, lalu **Buka SK aktif** di bagian atas untuk membuka PDF. Tautan **Kembali ke Tugas Saya** membawa Anda ke hasil dengan filter yang sama. Pada **Pertemuan**, slot Selasa menampilkan dua pertemuan selesai. Pada **Bukti kegiatan**, Anda bisa memilih PDF, JPEG, atau PNG lalu menautkannya ke tugas.
3. Masuk sebagai `tika`. Buka **SK Diterima** dan pilih `DEMO/01`. Waktu pembukaan pertama akan tampil setelah berkas dibuka. Di **Koreksi arsip**, ajukan koreksi untuk versi yang diterima. Pengelola dapat mengambil koreksi, menanggapi, dan menutupnya.
4. Masuk kembali sebagai `rina`. Buka **Laporan Saya** dan pilih draf **Ganjil 2026/2027**. Isi tugas dan bukti contoh sudah tersedia. Ajukan draf, lalu masuk sebagai `pengelola` untuk menunjuk `nadia`. Gunakan **Pemeriksaan Saya** di akun Nadia untuk meminta revisi atau menyetujui. Setelah revisi, Rina menanggapi catatan dan mengajukan putaran baru. Gunakan tautan cetak pada salinan pengajuan dan pilih **Cetak** atau **Simpan sebagai PDF** dari menu peramban.
5. Sebagai `pengelola`, buka **Rekap Prodi** dan pilih **Ganjil 2026/2027**. Tab **SK per unit dan jenis** (R2) menampilkan ringkasan **1 SK, 2 penugasan, dan 2 pertemuan selesai**, grafik berdasarkan jenis SK, serta rincian per unit. Pilih **Tahun Akademik 2024/2025** untuk melihat contoh dengan beberapa jenis SK. Pada semester demo, R1 menampilkan Rina dan Budi masing-masing **1 tugas, 1 SK** serta Tika **0 tugas, 0 SK**, dan R3 menampilkan kelas A Sistem Basis Data dengan **1 slot mingguan, 2 pertemuan selesai**.

### Alur data untuk responsi

Di **Detail SK → Tambah penugasan**, form HTML mengirim `POST index.php?aksi=buat-tugas`. `arcCreateTasks()` memeriksa akun pengelola, pilihan dosen dan slot, serta benturan jadwal. Satu transaksi menambah dua baris `penugasan` ketika Rina dan Budi dipilih. `dasar_penugasan` menautkan keduanya ke versi SK yang sama, sedangkan `alokasi_mengajar` menautkan keduanya ke slot Selasa yang sama. `Tugas Saya` mengunci ID dosen ke sesi, kemudian menelusuri mata kuliah melalui `alokasi_mengajar`, `jadwal_mengajar`, `kelas_kuliah`, dan `mata_kuliah`. `COUNT(DISTINCT id_sk)` pada R1 menjaga satu identitas surat tetap dihitung sekali untuk setiap dosen meski surat punya dua versi.

## Data dan pemulihan

- `database/schema.sql` berisi 31 tabel InnoDB. `database/hitung-seed.sql` memeriksa isi setiap tabel. Seed menyediakan antara lain 26 SK, 35 versi, 47 penugasan, 31 laporan, dan 11 akun.
- `database/laporan.sql` berisi R1–R3 dengan parameter PDO. Saat menjalankan langsung di SQL, ganti `:awal`, `:akhir`, dan `:id_semester` dengan nilai uji. Semester pembanding memakai ID 7, dari `2026-08-01` sampai `2027-01-31`.
- Jalankan `php tools/periksa-storage.php` ketika unggahan berhenti untuk memeriksa berkas hilang dan berkas tanpa metadata. Pemasang berkas demo menyiapkan ulang contoh yang hilang dan memeriksa isi berkas yang sudah ada.
- Untuk backup, hentikan penulisan aplikasi lalu simpan ekspor `mysqldump` dan salinan `storage/` pada waktu yang sama. Pulihkan ke skema kosong dan direktori storage salinan. Jalankan penghitungan seed atau hitung ulang semua tabel untuk data kerja, lalu periksa storage sebelum mengarahkan konfigurasi ke hasil pemulihan.

## Uji penerimaan

Pengujian tulis dilakukan pada salinan basis data. Pengujian baca dan masuk juga dilakukan pada Apache Laragon. Chrome 158 digunakan untuk pemeriksaan peramban.

| Uji | Hasil verifikasi |
| --- | --- |
| U01 | Pengelola dan dosen mendarat di menu masing-masing. Pemeriksa memperoleh akses dari penunjukan. Akun nonaktif ditolak. |
| U02 | Pembuatan satu SK dengan dua pengampu, dasar surat, alokasi bersama, dan pengiriman ulang form diuji. |
| U03 | Keunikan nomor per unit, unggah versi berikutnya, dan riwayat versi diuji. |
| U04 | Tika menerima salinan tanpa tugas pada semester demo. Waktu buka pertama tetap, tiket dapat melayani permintaan `Range`, dan akun di luar cakupan mendapat 404. |
| U05 | Pencarian mata kuliah, nomor, dan semester diuji. Sepuluh kali klik Terapkan hingga tabel terender memerlukan 63,7–82,6 ms pada Intel Core i3-1115G4 dan RAM 7,7 GiB. |
| U06 | Validasi moda, benturan waktu, dan slot pengampu bersama diuji. |
| U07 | Dua pencatatan pada slot dan tanggal yang sama membuat satu pertemuan. Pelaksana di luar alokasi, file 6 MiB, dan MIME yang salah ditolak. Bukti bersama dapat dibuka dosen setelah ditautkan. |
| U08 | Tika mengajukan koreksi umum. Tugas di luar lingkup ditolak, balasan pengelola terlihat, dan keputusan akhir menyimpan perbaikan bersama tanggapan. |
| U09 | Draf kosong tersimpan. Pengajuan kosong, tugas dosen lain, dan bukti tanpa kaitan ditolak. Pengiriman ulang mempertahankan putaran. |
| U10 | Pemeriksaan diri dan pemeriksa tanpa penugasan ditolak. Dua keputusan serentak menghasilkan satu sukses dan satu konflik 409. |
| U11 | Revisi dengan tanggapan menghasilkan putaran kedua. Salinan putaran pertama tetap, laporan disetujui terkunci, dan cetak berhasil. |
| U12 | R1–R3 cocok dengan angka DEMO/01. Dua versi dihitung sebagai satu SK, tiga pelaksana dihitung sebagai dua pertemuan. |
| U13 | Chrome dengan JavaScript dinonaktifkan menjalankan login keyboard dan navigasi. Halaman menghasilkan nol permintaan skrip. Form dan unggahan juga diuji langsung lewat HTTP. |
| U14 | Token salah, sesi kedaluwarsa, berkas hilang, dan kondisi bersamaan diuji. Tampilan 360 piksel, desktop, fokus keyboard, dan PDF dari cetak diperiksa. |
| U15 | Impor skema dan seed lewat phpMyAdmin berhasil pada basis data terpisah. Diperiksa 31 tabel, 44 FK, 37 CHECK, jumlah data, serta pengguna MySQL dengan hak DML. Pemulihan SQL dan 115 berkas menghasilkan hitungan baris dan hash berkas yang sama. |

Pada PHP 8.3.36 dan MySQL 8.4.13.1, impor skema dan seed, alur HTTP arsip hingga pemeriksaan, tiga rekap, serta uji pertemuan dan keputusan serentak berhasil. Uji phpMyAdmin, waktu pencarian Chrome, dan pengujian tampilan memakai instalasi Laragon pada komputer ini.

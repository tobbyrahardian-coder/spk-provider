SPK PROVIDER INTERNET - PETUNJUK INSTALASI

TEKNOLOGI
- PHP Native
- MySQL
- Bootstrap 5
- JavaScript / Chart.js
- XAMPP

CARA MENJALANKAN
1. Ekstrak folder spk-provider ke C:\xampp\htdocs\
2. Jalankan Apache dan MySQL dari XAMPP Control Panel.
3. Buka http://localhost/phpmyadmin
4. Pilih menu Import, lalu impor file database.sql.
5. Buka http://localhost/spk-provider/login.php

LOGIN AWAL
Username: admin
Password: password

FITUR
- Dashboard dan grafik nilai SAW
- CRUD alternatif/provider
- CRUD kriteria dan bobot
- Input matriks keputusan
- Normalisasi SAW otomatis (benefit dan cost)
- Perhitungan nilai preferensi
- Hasil ranking dan rekomendasi
- Cetak hasil
- Login dan logout

CATATAN DATA
Data provider, bobot, dan matriks awal merupakan data simulasi yang diambil dari rancangan tampilan PDF untuk menguji fungsi aplikasi. Verifikasi dan ganti dengan data penelitian serta sumber resmi sebelum digunakan sebagai hasil akademik.

CATATAN PERHITUNGAN
Aplikasi menghitung ulang hasil berdasarkan rumus SAW dan data database. Nilai hasil dapat berbeda dari angka yang terlihat di mockup apabila angka mockup tidak konsisten secara matematis dengan bobot dan matriks yang dicantumkan.

KEAMANAN
Ganti password akun admin setelah login untuk penggunaan lebih lanjut. Aplikasi ini merupakan prototipe lokal dan belum dikonfigurasi untuk deployment publik.

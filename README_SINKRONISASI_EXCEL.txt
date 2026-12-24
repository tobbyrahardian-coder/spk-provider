SINKRONISASI EXCEL SPK PROVIDER

- File template Excel tetap berada di folder utama proyek.
- Hasil sinkronisasi dibuat otomatis di folder storage/hasil_saw_provider.xlsx.
- Folder storage dilindungi .htaccess; unduh hasil melalui tombol Unduh Excel setelah login.
- Sinkronisasi dijalankan setelah data provider, kriteria, bobot, atau matriks berhasil disimpan/dihapus.
- Saat tombol Unduh Excel ditekan, workbook dibuat ulang dari data database terbaru.
- Pastikan folder storage dapat ditulis oleh PHP pada hosting. Jika hosting tidak membuat folder otomatis, buat folder storage secara manual dan atur permission agar PHP dapat menulis.
- File config/database.php tidak diubah; gunakan kredensial database yang memang berlaku di hosting.

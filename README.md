# SisaJejakUang_v1.1
Pengembangan 1 SisaJejakUang 

## Chat pengguna dan administrator

Jalankan `database/chat_messages.sql` pada database `db_sisajejakuang` setelah skema utama diimpor. Tabel `tb_chat_messages` menyimpan pesan secara permanen dan terhubung ke `tb_user`; menghapus akun pengguna akan menghapus percakapannya.

Dashboard pengguna menyediakan tombol chat mengambang dengan notifikasi pesan belum dibaca. Administrator dapat membuka **Chat Pengguna** di menu dashboard, memilih pengguna, lalu membalas dalam percakapan yang sama. Percakapan diperbarui otomatis setiap lima detik tanpa memuat ulang halaman.

API di `api/chat.php` menerima sesi login aplikasi. Aksi `send` dan `mark_read` menggunakan `POST` JSON serta token CSRF pada header `X-CSRF-Token`; aksi baca menggunakan `GET`:

- `send`: kirim pesan (`message`; administrator juga mengirim `user_id`).
- `history`: ambil hingga 200 pesan terbaru dalam urutan kronologis (administrator mengirim `user_id`).
- `mark_read`: tandai pesan masuk sebagai sudah dibaca (administrator mengirim `user_id`).
- `unread`: hitung pesan admin yang belum dibaca oleh pengguna.
- `conversations`: daftar percakapan dan jumlah pesan pengguna yang belum dibaca; khusus administrator.

Isi pesan dibatasi hingga 2.000 karakter. Akses riwayat selalu dibatasi pada pengguna yang terikat dengan sesi pengguna atau percakapan yang dipilih administrator.

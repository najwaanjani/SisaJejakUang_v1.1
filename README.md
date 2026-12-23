# SisaJejakUang v2

Aplikasi manajemen keuangan pribadi berbasis PHP & MySQL dengan skor kesehatan finansial v2, kalender pengeluaran, anggaran bertingkat dengan rollover otomatis, dan komunikasi dua arah antara pengguna dan administrator.

## Chat pengguna dan administrator

Jalankan `database/migrations/004_chat_messages.sql` (atau `database/chat_messages.sql`) pada database `db_sisajejakuang` setelah skema utama diimpor (`database/schema.sql` sudah menyertakan tabel ini). Tabel `tb_chat_messages` menyimpan pesan secara permanen dan terhubung ke `tb_user` (`ON DELETE CASCADE`); menghapus akun pengguna akan menghapus seluruh percakapannya.

Dashboard pengguna (`role = 'user'`) menyediakan tombol chat mengambang di kanan bawah (pada layar mobile berada tepat di atas tombol cepat `+`) dengan notifikasi pesan belum dibaca. Administrator dapat membuka **Chat Pengguna** di menu dashboard (atau tombol pintas **Chat** di header mobile Admin), memilih pengguna, lalu membalas dalam percakapan yang sama. Percakapan dan lencana unread diperbarui otomatis setiap lima detik tanpa memuat ulang halaman.

API di `api/chat.php` menggunakan sesi login aplikasi (`ChatService`) serta memvalidasi peran pengguna ke database. Aksi `send` dan `mark_read` menggunakan `POST` JSON serta token CSRF pada header `X-CSRF-Token`; aksi baca menggunakan `GET`:

- `send`: kirim pesan (`message` maks. 2.000 karakter; administrator juga mengirim `user_id`).
- `history`: ambil hingga 200 pesan terbaru dalam urutan kronologis (administrator mengirim `user_id`).
- `mark_read`: tandai pesan masuk sebagai sudah dibaca (administrator mengirim `user_id`).
- `unread`: hitung pesan admin yang belum dibaca oleh pengguna (`role = 'user'`).
- `conversations`: daftar percakapan dan jumlah pesan pengguna yang belum dibaca; khusus administrator.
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

// Package knowledgebase holds the knowledge that ships with the application:
// how this company's own systems work, written down rather than learned.
//
// It is data, not behaviour. Every entry describes what the billing system
// requires or does — which fields a form refuses to save without, which status
// follows which — so the assistant can answer "apa saja syarat daftar" or "kok
// internet saya mati padahal sudah bayar" from the real rules instead of from a
// guess. Nothing here grants the assistant permission to do anything; the scope
// guard is still appended after all retrieved knowledge.
//
// Each entry is written from the billing application's own validation rules and
// scheduled jobs. When a rule there changes, the text here is corrected and the
// seeder refreshes every row an operator has not taken over.
package knowledgebase

import "github.com/ragil/myasistant/internal/store"

// flow builds one shipped entry of the "alur sistem" kind.
func flow(title, category, keywords, body string) *store.Knowledge {
	return &store.Knowledge{
		Kind: store.KnowledgeFlow, Title: title, Category: category,
		Keywords: keywords, Body: body,
		Status: store.KnowledgeApproved, Source: store.KnowledgeSourceSystem,
	}
}

// term builds one shipped entry of the "istilah" kind.
func term(title, category, keywords, body string) *store.Knowledge {
	return &store.Knowledge{
		Kind: store.KnowledgeTerm, Title: title, Category: category,
		Keywords: keywords, Body: body,
		Status: store.KnowledgeApproved, Source: store.KnowledgeSourceSystem,
	}
}

// Billing returns the flows of the billing system: registration, survey,
// installation, activation, ticketing, invoicing, payment, suspension and the
// way back out of it.
//
// The bodies name the fields that are mandatory, because "data apa saja yang
// perlu" is the single most common question an operator or a customer asks, and
// an answer that misses one field costs a second round trip.
func Billing() []*store.Knowledge {
	return []*store.Knowledge{
		// ── Pendaftaran ────────────────────────────────────────────────────
		flow("Alur pendaftaran pelanggan baru (calon pelanggan)", "permintaan",
			"daftar pendaftaran registrasi calon pelanggan prospek pasang baru syarat data wajib",
			"Data WAJIB saat mendaftarkan calon pelanggan: nama, alamat, nomor WhatsApp, paket internet, zona, dan titik lokasi pemasangan (latitude/longitude — boleh dari klik peta atau link Google Maps). "+
				"Data opsional: email, NIK, foto KTP, foto rumah, alamat pemasangan terpisah, nama sales, add-on, dan catatan. "+
				"Status calon pelanggan berjalan: pending → approved (disetujui) → activated (sudah jadi pelanggan). "+
				"Tanpa paket, zona, atau titik lokasi, formulir tidak bisa disimpan."),
		flow("Alur pendaftaran dari formulir publik", "permintaan",
			"formulir pendaftaran online website request pemasangan nik email wajib",
			"Pendaftaran yang masuk dari formulir publik (permintaan pemasangan) WAJIB berisi: nama, alamat, nomor WhatsApp, NIK (angka, 6–20 digit), dan email. "+
				"Opsional: pilihan paket, pin lokasi, foto KTP, foto rumah, dan catatan. "+
				"Statusnya pending → processed (sudah diproses admin) atau rejected (ditolak). "+
				"Saat diproses, datanya dipindahkan menjadi calon pelanggan — foto KTP dan foto rumah ikut terbawa."),
		flow("Alur survei lokasi", "permintaan",
			"survei survey lokasi odp jalur foto hasil antrian pemasangan",
			"Survei dikerjakan sebagai tiket bertipe survei. Hasil survei harus dilengkapi lebih dulu (foto ODP, foto jalur, foto rumah, foto output ODP, dan catatan survei) — tanpa hasil survei, tiket tidak bisa dimasukkan ke antrian pemasangan. "+
				"Saat masuk antrian, calon pelanggan yang masih pending otomatis disetujui: ID pelanggan diusulkan dan akun PPPoE dibuat (untuk sambungan PPPoE), atau dikosongkan bila sambungannya IP statik."),

		// ── Pemasangan & aktivasi ─────────────────────────────────────────
		flow("Alur tiket pemasangan baru", "permintaan",
			"tiket pemasangan instalasi pasang baru foto wajib barang terpasang redaman tutup",
			"Tiket pemasangan TIDAK BISA diselesaikan sebelum lima foto lapangan diunggah: jalur FO pelanggan, modem/ONT, ODP, FO/Power, dan speedtest. "+
				"Selain itu minimal satu barang terpasang harus sudah dicatat untuk tiket itu. "+
				"Redaman (dBm) yang diinput teknisi selalu negatif dan hanya diterima pada rentang -1 sampai -50; nilai 0 atau positif ditolak sebagai salah ketik. "+
				"Teknisi boleh menutup hanya bila syarat foto dan barang terpenuhi."),
		flow("Alur aktivasi pelanggan", "permintaan",
			"aktivasi aktifkan pppoe ip statik mikrotik radius olt vlan modem sn tanggal tagihan",
			"Saat aktivasi, data teknis yang diisi: PPPoE username/password untuk sambungan PPPoE, atau IP, netmask, gateway, dan DNS untuk IP statik; SN modem; data OLT (port, ONT ID, profil, VLAN, gemport/tcont) bila dipakai; tanggal bergabung; dan ODP. "+
				"Perangkat MikroTik WAJIB dipilih, kecuali dicentang memakai RADIUS atau sistem berjalan dalam mode RADIUS. "+
				"Setelah aktivasi, calon pelanggan menjadi pelanggan dengan ID pelanggan yang sama dengan ID usulan, dan tanggal tagihan mengikuti pengaturan tanggal tagihan bawaan. Klik aktivasi dua kali tidak membuat pelanggan ganda."),

		// ── Tiket gangguan ────────────────────────────────────────────────
		flow("Alur tiket gangguan", "gangguan",
			"tiket gangguan keluhan laporan prioritas teknisi status open progress resolved closed nomor tiket",
			"Membuat tiket gangguan WAJIB mengisi judul keluhan dan prioritas (low, medium, high, atau critical). "+
				"Opsional: pelanggan, jenis keluhan, dan teknisi — penugasan otomatis memilih teknisi aktif dengan tiket berjalan paling sedikit. "+
				"Nomor tiket dibuat sistem dengan pola TKT-YYYYMMDD-urutan. "+
				"Status berjalan open → in_progress → resolved → closed, dan tiket gangguan hanya bisa ditutup setelah berstatus resolved. "+
				"Setiap progress wajib ada isi pesannya (maksimal 1000 karakter) dan pelanggan diberi tahu setiap status berubah. "+
				"Notifikasi WhatsApp ke pelanggan dan teknisi hanya terkirim bila admin menekan tombol kirim notifikasi — tombol buat tiket biasa tidak mengirim apa pun."),

		// ── Invoice & pembayaran ──────────────────────────────────────────
		flow("Alur invoice bulanan", "tagihan",
			"invoice tagihan bulanan periode jatuh tempo diskon biaya admin status unpaid paid overdue",
			"Membuat invoice WAJIB mengisi pelanggan, periode awal, periode akhir (harus setelah periode awal), dan tanggal jatuh tempo. Opsional: diskon, catatan, dan biaya admin. "+
				"Invoice ditolak bila periodenya bertumpang tindih dengan invoice pelanggan itu yang masih aktif. "+
				"Status invoice: unpaid, partial (dibayar sebagian), paid (lunas), overdue (lewat tempo), cancelled (dibatalkan), temporarily_off (ditunda sementara). "+
				"Jarak jatuh tempo bawaan diambil dari pengaturan jatuh tempo invoice."),
		flow("Alur invoice pemasangan baru", "tagihan",
			"invoice pemasangan baru tagihan pertama jam hitungan due manual",
			"Invoice pemasangan baru adalah invoice manual bertipe pemasangan_baru dengan jatuh tempo berhitung jam, bukan tanggal — bawaannya beberapa jam setelah dibuat (mengikuti pengaturan jatuh tempo pelanggan baru). "+
				"Invoice ini diproses rutin tersendiri, terpisah dari invoice bulanan, supaya pelanggan tidak di-isolir dan ditegur dua kali untuk tagihan yang sama."),
		flow("Alur pembayaran invoice", "tagihan",
			"bayar pembayaran lunas cash transfer titip bayar doku xendit midtrans bukti",
			"Mencatat pembayaran WAJIB mengisi jumlah (minimal 1) dan metode: cash, transfer, midtrans, xendit, atau doku. Transfer boleh menyertakan info rekening, dan itu ikut tercatat di catatan pembayaran. "+
				"Titip bayar WAJIB mengisi nama orang yang menitipkan. "+
				"Invoice yang sudah lunas atau dibatalkan tidak bisa menerima pembayaran lagi, dan pembayaran dengan jumlah sama dalam 15 detik dianggap klik ganda sehingga tidak dicatat dua kali. "+
				"Pelunasan yang menuntaskan tunggakan akan membuka isolir bila syarat pemulihan terpenuhi."),

		// ── Isolir ────────────────────────────────────────────────────────
		flow("Alur isolir otomatis karena tunggakan", "tagihan",
			"isolir suspend diputus internet mati tunggakan overdue toleransi profil radius mikrotik",
			"Invoice yang belum lunas dan sudah lewat jatuh tempo ditandai overdue — kecuali ada janji bayar yang masih berlaku atau invoicenya ditandai off sementara. "+
				"Pelanggan di-isolir setelah melewati masa toleransi keterlambatan (dihitung dari jatuh tempo ditambah hari toleransi di pengaturan), dan hanya bila status pelanggannya aktif atau off sementara serta layanannya belum isolir. "+
				"Saat isolir: status layanan menjadi isolir, profil PPPoE di MikroTik dipindah ke profil ISOLIR (sambungan IP statik lewat address-list), grup RADIUS dipindah ke ISOLIR, dan sesi yang sedang berjalan diputus supaya profil baru langsung berlaku. "+
				"Pemeriksaan ini berjalan otomatis setiap setengah menit."),
		flow("Alur buka isolir / reaktivasi", "tagihan",
			"buka isolir reaktivasi sudah bayar belum nyala aktif kembali bulan berjalan",
			"Isolir dibuka otomatis hanya bila dua syarat terpenuhi: (1) tidak ada tagihan belum lunas yang sudah lewat tempo, dan (2) pelanggan sudah tertagih sampai bulan berjalan. "+
				"Jadi membayar tagihan bulan lalu saja tidak membuka isolir kalau tagihan bulan ini belum ada atau belum lunas. "+
				"Saat dibuka, profil paket dan grup RADIUS dikembalikan lalu sesi diputus sekali supaya profil barunya terpakai. "+
				"Ada rutin pengaman yang memeriksa ulang pelanggan isolir setiap setengah menit, sehingga pelanggan yang sudah bayar tetap pulih walau dorongan pertama ke perangkat gagal."),
		flow("Alur janji bayar (penundaan jatuh tempo)", "tagihan",
			"janji bayar pending tunda jatuh tempo minta tempo belum bisa bayar",
			"Janji bayar diisi dengan tanggal, dan tanggalnya WAJIB setelah hari ini. "+
				"Selama janji bayar masih berlaku, invoice tidak dihitung lewat tempo dan isolir ditunda; invoice yang sudah berstatus overdue dikembalikan menjadi unpaid. "+
				"Untuk invoice yang jatuh temponya berhitung jam (misalnya pemasangan baru), penundaan mengubahnya menjadi jatuh tempo tanggal tanpa hitungan jam."),
		flow("Alur off sementara", "tagihan",
			"off sementara libur berhenti sementara tidak dipakai temporarily off",
			"Invoice yang belum lunas bisa ditandai off sementara sehingga tidak ditagih dan tidak memicu isolir; invoice yang sudah lunas tidak bisa ditandai. Menandai ulang akan mengembalikannya menjadi unpaid. "+
				"Pelanggan juga bisa berstatus off sementara, dan pelanggan off sementara yang sudah terjadwal akan diproses menjadi isolir oleh penjadwal. "+
				"Pengingat WhatsApp jatuh tempo tidak dikirim ke pelanggan yang off permanen maupun off sementara."),
		flow("Alur pengingat jatuh tempo WhatsApp", "tagihan",
			"pengingat reminder jatuh tempo whatsapp sebelum tagihan dikirim",
			"Pengingat tagihan dikirim otomatis beberapa hari sebelum jatuh tempo (jumlah harinya diatur di pengaturan, bawaannya tiga hari), pada jam yang dijadwalkan. "+
				"Yang dikirimi hanya invoice berstatus unpaid atau partial, dan hanya pelanggan yang tidak off permanen maupun off sementara. "+
				"Bila jatuh tempo diundur lewat janji bayar, pengingat mengikuti tanggal janji itu."),

		// ── Relokasi & dismantle ──────────────────────────────────────────
		flow("Alur relokasi (pindah alamat)", "permintaan",
			"relokasi pindah alamat rumah geser titik lokasi baru tiket",
			"Tiket relokasi WAJIB mengisi pelanggan, alamat baru, dan titik lokasi baru (latitude dan longitude). "+
				"Opsional: teknisi, foto rumah baru, catatan, perpindahan zona, dan data teknis tujuan. "+
				"Status berjalan pending → in_progress → done atau cancelled. "+
				"Detail OLT di lokasi baru (port, ONT, konfigurasi) dilengkapi teknisi saat aktivasi di lapangan, bukan saat tiket dibuat."),
		flow("Alur dismantle (penarikan alat)", "permintaan",
			"dismantle penarikan alat berhenti langganan cabut modem inventaris",
			"Saat memproses penarikan alat, daftar alat diisi per baris: nama alat WAJIB, jumlah dan nomor seri opsional. Teknisi dan catatan opsional. "+
				"Status tiket dismantle berjalan pending → in_progress → done atau cancelled. "+
				"Bila status alatnya sudah berubah dari belum diambil, tiket itu tidak bisa diproses ulang — ini mencegah satu penarikan tercatat dua kali."),

		// ── Istilah yang sering tertukar ──────────────────────────────────
		term("Status pelanggan dan status layanan", "tagihan",
			"status pelanggan layanan aktif isolir inactive off sementara beda",
			"Dua status yang sering tertukar. Status pelanggan: active (berlangganan), inactive (berhenti/off permanen), dan off sementara. "+
				"Status layanan hanya dua: aktif atau isolir. "+
				"Jadi pelanggan bisa berstatus active tetapi layanannya isolir karena menunggak — itu bukan pemutusan langganan, dan pulih sendiri setelah tagihannya bersih. "+
				"Nomor dokumen: tiket memakai pola TKT-tanggal-urutan, invoice memakai awalan INV."),
	}
}

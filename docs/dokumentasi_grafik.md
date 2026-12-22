# Dokumentasi Struktur File SisaJejakUang v2 (Laravel 9 + Inertia Vue 3)

Dokumen ini memvisualisasikan struktur direktori dan berkas lengkap repositori **SisaJejakUang v2** pada branch `laravel-inertia` menggunakan sintaks **Graphviz (DOT)**. Setiap diagram dipisah berdasarkan lapisan arsitektur agar mudah dibaca dan dipetakan.

---

## 1. Struktur Direktori Tingkat Root (`sisajejakuang_v2/`)

Diagram berikut menggambarkan pembagian folder utama Laravel + Vite + Vue 3 di tingkat root proyek beserta berkas konfigurasi proyek.

```dot
digraph RootStructure {
    graph [rankdir=LR, splines=ortho, nodesep=0.35, ranksep=0.75, fontname="Segoe UI", bgcolor="white"];
    node [shape=box, style="rounded,filled", fontname="Segoe UI", fontsize=10, margin="0.14,0.08"];
    edge [color="#64748B", arrowsize=0.7];

    root [label="sisajejakuang_v2/\n(Laravel 9 + Inertia Vue 3)", fillcolor="#4F46E5", fontcolor="white", color="#3730A3", fontsize=11, penwidth=1.5];

    subgraph cluster_app_dirs {
        label="Direktori Aplikasi & Infrastruktur";
        style="rounded,dashed";
        color="#CBD5E1";
        fontcolor="#334155";

        d_app [label="app/\n(Domain, Services, Models,\nControllers, Mail, Requests)", fillcolor="#EEF2FF", color="#6366F1"];
        d_res [label="resources/\n(Vue 3 SPA, Blade Views,\nTailwind CSS)", fillcolor="#ECFDF5", color="#10B981"];
        d_routes [label="routes/\n(web.php, api.php,\nconsole.php, channels.php)", fillcolor="#FEF3C7", color="#F59E0B"];
        d_db [label="database/\n(16 Migrations, schema.sql,\nSeeders, Factories)", fillcolor="#FFF1F2", color="#F43F5E"];
        d_cfg [label="config/\n(17 File Konfigurasi Laravel,\nsisajejakuang.php, inertia.php)", fillcolor="#F1F5F9", color="#64748B"];
        d_pub [label="public/\n(index.php, assets/ landing,\nbuild/ Vite, uploads/)", fillcolor="#F0FDF4", color="#22C55E"];
        d_tests [label="tests/\n(Unit 3, Integration 8,\nFeature 7)", fillcolor="#FAF5FF", color="#A855F7"];
        d_docs [label="docs/ & dokumentasi/\n(Docs Arsitektur, Hasil Uji,\nPanduan Migrasi & Fitur)", fillcolor="#ECFEFF", color="#06B6D4"];
        d_sys [label="bootstrap/, storage/, lang/\n(Runtime Cache, Logs,\nPrivate Receipts, Validasi)", fillcolor="#F8FAFC", color="#94A3B8"];
    }

    subgraph cluster_root_files {
        label="Berkas Konfigurasi Root";
        style="rounded,dashed";
        color="#CBD5E1";
        fontcolor="#334155";

        f_artisan [label="artisan\n(CLI Laravel)", fillcolor="#FFFFFF", color="#94A3B8"];
        f_comp [label="composer.json & composer.lock\n(Laravel 9, Inertia, OpenSpout v4)", fillcolor="#FFFFFF", color="#94A3B8"];
        f_pkg [label="package.json & package-lock.json\n(Vue 3, Vite, Tailwind, Lucide)", fillcolor="#FFFFFF", color="#94A3B8"];
        f_vite [label="vite.config.js & postcss.config.js\n& tailwind.config.js", fillcolor="#FFFFFF", color="#94A3B8"];
        f_phpu [label="phpunit.xml\n(Suite Unit, Integration, Feature)", fillcolor="#FFFFFF", color="#94A3B8"];
        f_meta [label="README.md, .env.example,\n.editorconfig, .gitignore", fillcolor="#FFFFFF", color="#94A3B8"];
    }

    root -> {d_app d_res d_routes d_db d_cfg d_pub d_tests d_docs d_sys};
    root -> {f_artisan f_comp f_pkg f_vite f_phpu f_meta};
}
```

---

## 2. Struktur Backend PHP (`app/`)

Direktori `app/` memisahkan aturan matematika murni (`Domain/`), transaksi database atomik (`Services/`), ORM (`Models/`), email kolaborasi (`Mail/`), validasi request (`Http/Requests/`), dan pengendali route (`Http/Controllers/`).

```dot
digraph BackendStructure {
    graph [rankdir=LR, nodesep=0.25, ranksep=0.7, fontname="Segoe UI", bgcolor="white"];
    node [shape=box, style="rounded,filled", fontname="Segoe UI", fontsize=9.5, margin="0.12,0.06"];
    edge [color="#64748B", arrowsize=0.65];

    app_root [label="app/", fillcolor="#4F46E5", fontcolor="white", color="#3730A3", fontsize=11];

    // Domain
    subgraph cluster_domain {
        label="app/Domain/ (Logika Murni)";
        style=rounded; color="#6366F1"; fillcolor="#EEF2FF";
        dom_bp [label="BudgetPeriod.php", fillcolor="#FFFFFF", color="#818CF8"];
        dom_fh [label="FinancialHealth.php", fillcolor="#FFFFFF", color="#818CF8"];
        dom_kf [label="KalenderFormat.php", fillcolor="#FFFFFF", color="#818CF8"];
        dom_rec [label="Recommendations.php", fillcolor="#FFFFFF", color="#818CF8"];
        dom_sc [label="ScoringConfig.php", fillcolor="#FFFFFF", color="#818CF8"];
    }

    // Services
    subgraph cluster_services {
        label="app/Services/ (17 Layanan Transaksional PDO)";
        style=rounded; color="#059669"; fillcolor="#ECFDF5";
        svc_adm [label="AdminRoleService.php\nAuthService.php\nSystemLogger.php", fillcolor="#FFFFFF", color="#34D399"];
        svc_book [label="BookAccessService.php\nBukuTabunganService.php\nPemasukanService.php", fillcolor="#FFFFFF", color="#34D399"];
        svc_bud [label="AnggaranService.php\nBudgetPeriodService.php\nTingkatService.php", fillcolor="#FFFFFF", color="#34D399"];
        svc_trx [label="TransaksiService.php\nDailyExpenseService.php\nNotificationService.php", fillcolor="#FFFFFF", color="#34D399"];
        svc_rep [label="DashboardService.php\nFinancialHealthService.php\nSkorBulananService.php", fillcolor="#FFFFFF", color="#34D399"];
        svc_exp [label="ExcelExportService.php\nChatService.php", fillcolor="#FFFFFF", color="#34D399"];
    }

    // Models & Mail
    subgraph cluster_models {
        label="app/Models/ (14 Model Eloquent) & app/Mail/";
        style=rounded; color="#E11D48"; fillcolor="#FFF1F2";
        mod_core [label="User.php\nBukuTabungan.php\nBukuTabunganMember.php\nBukuTabunganInvitation.php", fillcolor="#FFFFFF", color="#FB7185"];
        mod_fin [label="Pemasukan.php\nTransaksi.php\nAnggaran.php\nPeriodeAnggaran.php\nTingkatAnggaran.php", fillcolor="#FFFFFF", color="#FB7185"];
        mod_sys [label="Kategori.php\nNotifikasi.php\nSkorBulanan.php\nChatMessage.php\nSystemLog.php", fillcolor="#FFFFFF", color="#FB7185"];
        mail_share [label="app/Mail/\nBookShareInvitationMail.php", fillcolor="#FFE4E6", color="#E11D48"];
    }

    // Controllers
    subgraph cluster_controllers {
        label="app/Http/Controllers/";
        style=rounded; color="#D97706"; fillcolor="#FFFBEB";
        ctl_base [label="Controller.php\nAuthController.php\nChatController.php", fillcolor="#FFFFFF", color="#FBBF24"];
        ctl_user [label="User/ (10 Controller)\nAccountController.php\nBookShareController.php\nBudgetController.php\nCustomCategoryController.php\nDashboardController.php\nIncomeController.php\nNotificationController.php\nSettingsController.php\nTierController.php\nTransactionController.php", fillcolor="#FFFFFF", color="#FBBF24"];
        ctl_admin [label="Admin/ (6 Controller)\nDashboardController.php\nDatabaseExportController.php\nLogController.php\nMasterCategoryController.php\nPageController.php\nUserAuditController.php", fillcolor="#FFFFFF", color="#FBBF24"];
    }

    // Requests, Middleware, Console, Providers
    subgraph cluster_infra {
        label="Requests, Middleware, Console & Providers";
        style=rounded; color="#475569"; fillcolor="#F8FAFC";
        req_all [label="app/Http/Requests/\nAuth/ (Login, Register, UpdateProfile)\nUser/ (StoreAccount, UpdateAccount,\nStoreBatchIncome, StoreBookShareInvite,\nStoreBudget, UpdateBudget,\nSaveTier, SaveTransaction)\nChatSendRequest, StoreCategoryRequest", fillcolor="#FFFFFF", color="#94A3B8"];
        mid_all [label="app/Http/Middleware/\nEnsureAdmin.php, EnsureSuperAdmin.php,\nHandleInertiaRequests.php, Authenticate.php,\nVerifyCsrfToken.php (+6 middleware Laravel)", fillcolor="#FFFFFF", color="#94A3B8"];
        con_all [label="app/Console/Kernel.php\nBackfillMonthlyScores.php\nMigrateLegacyReceipts.php\napp/Exceptions/Handler.php\napp/Providers/ (5 Provider)", fillcolor="#FFFFFF", color="#94A3B8"];
    }

    app_root -> {dom_bp svc_adm mod_core ctl_base req_all};
    dom_bp -> {dom_fh dom_kf dom_rec dom_sc} [style=invis];
    svc_adm -> {svc_book svc_bud svc_trx svc_rep svc_exp} [style=invis];
    mod_core -> {mod_fin mod_sys mail_share} [style=invis];
    ctl_base -> {ctl_user ctl_admin} [style=invis];
    req_all -> {mid_all con_all} [style=invis];
}
```

---

## 3. Struktur Frontend Vue 3, Views, CSS & Aset (`resources/` & `public/`)

Diagram berikut merinci halaman Inertia (`Pages/`), komponen UI modular (`Components/`), komposabel reaktif (`Composables/`), utilitas (`Utils/`), Blade views, serta aset publik hasil kompilasi Vite.

```dot
digraph FrontendStructure {
    graph [rankdir=LR, nodesep=0.25, ranksep=0.75, fontname="Segoe UI", bgcolor="white"];
    node [shape=box, style="rounded,filled", fontname="Segoe UI", fontsize=9.5, margin="0.12,0.06"];
    edge [color="#64748B", arrowsize=0.65];

    res_root [label="resources/ & public/", fillcolor="#059669", fontcolor="white", color="#065F46", fontsize=11];

    subgraph cluster_views {
        label="resources/views/ & css/";
        style=rounded; color="#0284C7"; fillcolor="#F0F9FF";
        v_blade [label="resources/views/\nlanding.blade.php (Publik)\napp.blade.php (Root @inertia)\nemails/book-share-invitation.blade.php\nwelcome.blade.php", fillcolor="#FFFFFF", color="#38BDF8"];
        v_css [label="resources/css/app.css\n(Tailwind + .glass-card + .chat-scroll)", fillcolor="#FFFFFF", color="#38BDF8"];
    }

    subgraph cluster_js_core {
        label="resources/js/ Core, Layouts & Utils";
        style=rounded; color="#7C3AED"; fillcolor="#F5F3FF";
        js_entry [label="app.js\nbootstrap.js", fillcolor="#FFFFFF", color="#A78BFA"];
        js_layout [label="Layouts/\nAppLayout.vue\n(Double-Pane Sidebar, Bottom Nav,\nChat Widget, Quick FAB)", fillcolor="#FFFFFF", color="#A78BFA"];
        js_comp [label="Composables/\nuseChatPolling.js\nuseQuickTransactionModal.js\nuseToastBus.js", fillcolor="#FFFFFF", color="#A78BFA"];
        js_util [label="Utils/\nformatters.js\nimageCompression.js", fillcolor="#FFFFFF", color="#A78BFA"];
    }

    subgraph cluster_pages {
        label="resources/js/Pages/";
        style=rounded; color="#4F46E5"; fillcolor="#EEF2FF";
        pg_auth [label="Auth/LoginRegister.vue\nFoundationReady.vue", fillcolor="#FFFFFF", color="#818CF8"];
        pg_user [label="User/ (6 Halaman)\nDashboard.vue\nAccounts.vue\nInvitationAccept.vue\nTransactions.vue\nNotifications.vue\nSettings.vue", fillcolor="#FFFFFF", color="#818CF8"];
        pg_admin [label="Admin/ (7 Halaman)\nDashboard.vue\nChats.vue\nUsers.vue\nCategories.vue\nLogs.vue\nGuide.vue\nSettings.vue", fillcolor="#FFFFFF", color="#818CF8"];
    }

    subgraph cluster_components {
        label="resources/js/Components/";
        style=rounded; color="#D97706"; fillcolor="#FFFBEB";
        cmp_global [label="Global\nAccountSettingsForm.vue\nReceiptPreviewModal.vue\nToastBanner.vue\nUserChatWidget.vue", fillcolor="#FFFFFF", color="#FBBF24"];
        cmp_acc [label="Accounts/\nAccountModal.vue\nBookShareModal.vue\nBudgetModal.vue\nIncomeBatchModal.vue\nManageTiersModal.vue", fillcolor="#FFFFFF", color="#FBBF24"];
        cmp_trx [label="Transactions/ & Calendar/\nGeneralLedgerCard.vue\nLedgerDetailModal.vue\nLedgerPdfPreviewModal.vue\nCustomCategoriesCard.vue\nTransactionFormModal.vue\nExpenseCalendarCard.vue\nCalendarDayModal.vue\nSnapshotSummaryModal.vue", fillcolor="#FFFFFF", color="#FBBF24"];
        cmp_exp [label="Exports/, User/ & Admin/\nLedgerExcelPreviewModal.vue\nMoneyTrailRecapModal.vue\nMonthlyExpenseChart.vue\nUserSummaryModal.vue\nWeeklyLineChart.vue", fillcolor="#FFFFFF", color="#FBBF24"];
    }

    subgraph cluster_public {
        label="public/";
        style=rounded; color="#16A34A"; fillcolor="#F0FDF4";
        pub_files [label="index.php, .htaccess, robots.txt, favicon.ico\nassets/ (css, fonts, img, js Landing Page)\nuploads/receipts/ (legacy fallback)\nbuild/ (Vite Manifest & Bundle JS/CSS)", fillcolor="#FFFFFF", color="#4ADE80"];
    }

    res_root -> {v_blade js_entry pg_auth cmp_global pub_files};
    v_blade -> v_css [style=invis];
    js_entry -> {js_layout js_comp js_util} [style=invis];
    pg_auth -> {pg_user pg_admin} [style=invis];
    cmp_global -> {cmp_acc cmp_trx cmp_exp} [style=invis];
}
```

---

## 4. Struktur Database, Routing, Config, Pengujian & Dokumentasi

Diagram keempat memetakan seluruh migrasi database (`database/migrations/`), skema SQL, konfigurasi Laravel (`config/`), file route (`routes/`), suite pengujian (`tests/`), dan dokumen referensi (`docs/` & `dokumentasi/`).

```dot
digraph InfraTestsDocs {
    graph [rankdir=LR, nodesep=0.25, ranksep=0.75, fontname="Segoe UI", bgcolor="white"];
    node [shape=box, style="rounded,filled", fontname="Segoe UI", fontsize=9.5, margin="0.12,0.06"];
    edge [color="#64748B", arrowsize=0.65];

    hub [label="Infrastruktur, Pengujian\n& Dokumentasi", fillcolor="#334155", fontcolor="white", color="#0F172A", fontsize=11];

    subgraph cluster_db {
        label="database/";
        style=rounded; color="#E11D48"; fillcolor="#FFF1F2";
        db_sql [label="schema.sql\nseed_test.sql\nchat_messages.sql\nfactories/UserFactory.php\nseeders/DatabaseSeeder.php", fillcolor="#FFFFFF", color="#FB7185"];
        db_mig1 [label="migrations/ (Awal - v2)\n2019_12_14_000001_personal_access_tokens\n2026_12_01_000001_tb_user\n2026_12_01_000002_tb_buku_tabungan\n2026_12_01_000003_tb_tingkat_anggaran\n2026_12_01_000004_tb_anggaran\n2026_12_01_000005_tb_periode_anggaran\n2026_12_01_000006_tb_kategori\n2026_12_01_000007_tb_transaksi\n2026_12_01_000008_tb_notifikasi\n2026_12_01_000009_tb_system_logs\n2026_12_01_000010_tb_skor_bulanan\n2026_12_01_000011_tb_chat_messages", fillcolor="#FFFFFF", color="#FB7185"];
        db_mig2 [label="migrations/ (MD 3 & MD 4)\n2026_12_21_000001_tb_pemasukan\n2026_12_21_000002_tb_buku_tabungan_members\n2026_12_21_000003_tb_buku_tabungan_invitations\n2026_12_21_000004_tb_notifikasi_unique_key", fillcolor="#FFE4E6", color="#E11D48"];
    }

    subgraph cluster_routes_cfg {
        label="routes/ & config/";
        style=rounded; color="#D97706"; fillcolor="#FFFBEB";
        rt_files [label="routes/\nweb.php (59 Route Aplikasi)\napi.php, channels.php, console.php", fillcolor="#FFFFFF", color="#FBBF24"];
        cfg_files [label="config/ (17 File)\napp.php, auth.php, database.php, mail.php,\ninertia.php, sisajejakuang.php, filesystems.php,\nsession.php, cache.php, logging.php, queue.php,\nservices.php, cors.php, sanctum.php, hashing.php,\nbroadcasting.php, view.php", fillcolor="#FFFFFF", color="#FBBF24"];
    }

    subgraph cluster_tests {
        label="tests/ (87 Passed Tests)";
        style=rounded; color="#9333EA"; fillcolor="#FAF5FF";
        t_unit [label="Unit/\nBudgetPeriodTest.php\nFinancialHealthTest.php\nSmokeTest.php", fillcolor="#FFFFFF", color="#C084FC"];
        t_int [label="Integration/\nBudgetPeriodServiceTest.php\nChatServiceTest.php\nNotificationServiceTest.php\nP3FeatureCoverageTest.php\nServiceCoverageTest.php\nSkorBulananServiceTest.php\nTingkatAndSecurityTest.php\nTransaksiServiceTest.php", fillcolor="#FFFFFF", color="#C084FC"];
        t_feat [label="Feature/ & Bootstrap\nAuthAndRoleTest.php\nBackdateAndInertiaPropsTest.php\nBookSharingTest.php\nFinanceAndChatControllerTest.php\nFoundationSetupTest.php\nIncomeAndExcelExportTest.php\nPhase1And2EnhancementsTest.php\nTestCase.php, CreatesApplication.php, bootstrap.php", fillcolor="#FFFFFF", color="#C084FC"];
    }

    subgraph cluster_docs {
        label="docs/ & dokumentasi/";
        style=rounded; color="#0891B2"; fillcolor="#ECFEFF";
        doc_main [label="docs/\nSOURCE_CODE.md\nhasil-pengujian.md\ndokumentasi_grafik.md\nDOKUMENTASI_CRUD_FITUR.md", fillcolor="#FFFFFF", color="#22D3EE"];
        doc_hist [label="dokumentasi/\n01..04_LARAVEL_&_VUE3_*.md\nPENGEMBANGAN_01..04_*.md\nPANDUAN_PENGEMBANGAN_*.md\nPANDUAN_PERBAIKAN.md\nProposal_Proyek_2_2026-2027_SisaJejakUang.pdf", fillcolor="#FFFFFF", color="#22D3EE"];
    }

    hub -> {db_sql rt_files t_unit doc_main};
    db_sql -> {db_mig1 db_mig2} [style=invis];
    rt_files -> cfg_files [style=invis];
    t_unit -> {t_int t_feat} [style=invis];
    doc_main -> doc_hist [style=invis];
}
```

---

## 5. Alur Keterkaitan Lapisan Sistem (Arsitektur Eksekusi)

Diagram terakhir merangkum bagaimana permintaan pengguna mengalir dari tampilan Blade/Vue 3 melewati middleware, validasi FormRequest, controller, layanan transaksional PDO, hingga database MySQL dan ekspor OpenSpout.

```dot
digraph RequestFlow {
    graph [rankdir=LR, splines=polyline, nodesep=0.4, ranksep=0.75, fontname="Segoe UI", bgcolor="white"];
    node [shape=box, style="rounded,filled", fontname="Segoe UI", fontsize=10, margin="0.14,0.08"];
    edge [color="#475569", arrowsize=0.75, fontname="Segoe UI", fontsize=8.5];

    browser [label="Browser\n(Landing Blade /\nVue 3 SPA Inertia)", fillcolor="#E0E7FF", color="#4F46E5"];
    routes [label="routes/web.php\n+ Middleware\n(auth, web/CSRF,\nadmin, super_admin,\nHandleInertiaRequests)", fillcolor="#FEF3C7", color="#D97706"];
    req [label="FormRequest\n(Auth, User,\nBatchIncome, Share)", fillcolor="#FCE7F3", color="#DB2777"];
    ctrl [label="Controllers\n(Auth, Chat,\nUser/*, Admin/*)", fillcolor="#DCFCE7", color="#16A34A"];
    svc [label="app/Services/\n& app/Domain/\n(FOR UPDATE +\nSAVEPOINT PDO)", fillcolor="#D1FAE5", color="#059669"];
    db [label="MySQL 8\n(db_sisajejakuang)\n16 Tabel tb_*", fillcolor="#FFE4E6", color="#E11D48"];
    out [label="Output Eksternal\n- OpenSpout .xlsx / CSV\n- BookShareInvitationMail\n- Storage Struk Privat", fillcolor="#F3E8FF", color="#9333EA"];

    browser -> routes [label="HTTP / X-Inertia"];
    routes -> req [label="Lolos Auth & CSRF"];
    req -> ctrl [label="Validated Input"];
    ctrl -> svc [label="Operasi Bisnis"];
    svc -> db [label="Query PDO / Lock"];
    svc -> out [label="File / Email / Storage"];
    ctrl -> browser [label="Inertia::render /\nInertia::location('/') /\nJSON / Download"];
}
```

# YBS Forum

**TR —** Ücretsiz ve açık kaynak (MIT) forum yazılımı. PHP 8.1+ ve MySQL/MariaDB ile çalışır, bağımlılık gerektirmez, tarayıcıdaki **kurulum sihirbazıyla** birkaç dakikada kurulur. Türkçe ve İngilizce yerleşik gelir; yeni diller dil paketiyle eklenir. Yönetim paneli, grup/izin matrisi, moderasyon araçları, temalar, eklentiler, e-posta kuyruğu ve SEO araçları içerir.

**EN —** Free and open-source (MIT) forum software. Runs on PHP 8.1+ and MySQL/MariaDB with no third-party dependencies and installs in minutes with the **browser setup wizard**. Turkish and English are built in; more languages are added as language packs. Includes an admin panel, group/permission matrix, moderation tools, themes, plugins, an e-mail queue and SEO tools.

## Quick start
1. Unzip and point your web server's document root to the `public/` folder.
2. Create an empty utf8mb4 database and user.
3. Open `https://your-site/kur/` and follow the wizard (language, requirements, database, site, administrator).
4. Delete `public/kur`, add the two cron jobs shown by the wizard, and read `deploy/GUVENLIK.md`.

Details: `README-KURULUM.md` · Plugins: `docs/EKLENTI.md` · API: `docs/API.md`
Licence: MIT (`LICENSE`). The legal pages created by the installer are generic templates, not legal advice.

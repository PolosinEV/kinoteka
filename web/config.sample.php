<?php
// Образец настроек Кинотеки.
// Скопируйте этот файл в config.php и заполните. config.php не входит в обновления и не публикуется.
// Sample settings: copy this file to config.php and fill it in. config.php is never overwritten by updates.
return [
    // Язык сайта и админки по умолчанию: 'ru' или 'en'. Каждый посетитель может переключить его для себя
    // Default language of the site and admin panel: 'ru' or 'en'. Every visitor can switch it for themselves
    'lang' => 'ru',

    // MySQL / MariaDB (в XAMPP по умолчанию: root без пароля / XAMPP default: root, no password)
    'db_host' => '127.0.0.1',
    'db_port' => 3306,
    'db_name' => 'kinoteka',
    'db_user' => 'root',
    'db_pass' => '',

    // Пароль для входа в админку (/admin/). Пока он пустой, вход закрыт.
    // Admin panel password (/admin/). While it is empty, nobody can sign in.
    'admin_password' => '',

    // Кинопоиск. Провайдер: 'unofficial' — ключ на https://kinopoiskapiunofficial.tech, 'dev' — kinopoisk.dev (poiskkino.dev)
    // Kinopoisk, a Russian movie database (optional): provider and API key. Wikipedia works without a key
    'kp_provider' => 'unofficial',
    'kp_api_key'  => '',
    // Адрес API для провайдера 'dev' (если сервис сменит домен — поменяйте здесь) / API address for the 'dev' provider
    'kp_dev_url'  => 'https://api.kinopoisk.dev',

    // Корень медиатеки на NAS, как в movies_list.csv. Обратные косые черты удваиваются: \\NAS\Movies
    // Media library root on the NAS, as in movies_list.csv. Backslashes are doubled
    'nas_root' => '\\\\NAS\\Movies',
];

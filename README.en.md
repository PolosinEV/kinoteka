# Kinoteka

[Русский](README.md)

![Kinoteka on a TV, a computer and a phone](docs/images/en/hero.png)

A home catalog of movies and series stored on your NAS: a website with an admin panel, and an app for Android TV and phones. The interface is available in English and Russian.

| Folder | Contents |
|---|---|
| `web/` | Website and admin panel: PHP, MySQL or MariaDB |
| `android/` | App for TVs and phones |
| `installer/` | Windows installer |
| `docs/` | Development and release notes (in Russian) |

Downloads are on the [releases](https://github.com/PolosinEV/kinoteka/releases) page.

## Screenshots

| Catalog on the site | Series page |
|---|---|
| ![Catalog on the site](docs/images/en/site.png) | ![Series page](docs/images/en/card.png) |
| **App on a TV** | **Admin panel** |
| ![App on a TV](docs/images/en/tv.png) | ![Admin panel](docs/images/en/admin.png) |

App on a phone:

![App on a phone](docs/images/en/phone.png)

The movies and posters in the screenshots are fictional.

## Install on Windows

For a computer that has no web server yet. Requires 64-bit Windows 10 (1703) or later.

1. Run `kinoteka-setup-X.Y.Z.exe`, choose the language and answer the questions: NAS address, library folder, database name, admin password.
2. Choose an empty catalog or two samples.
3. The last page shows the site address for your TV and phone.
4. Sign in to the admin panel and upload your file list under “Import”.

To update, run the new installer over the old version. Your data and settings are kept.

## Install on your own web server

Requires PHP 8 with `pdo_mysql`, MySQL or MariaDB, and Apache with `.htaccess` enabled. XAMPP works.

1. Copy the contents of `web/` to the site folder.
2. Copy `config.sample.php` to `config.php`. Set the database access, the admin password and `'lang' => 'en'`.
3. Open `http://your-site/install.php`, enter the media folder and click “Install”.
4. Sign in at `http://your-site/admin/` and upload your file list under “Import”. The PowerShell command that creates it is shown there.

The site is made for a home network. Do not expose it to the internet.

## Features

- Titles are filled in from Wikipedia and from sources you connect.
- Ratings on posters, in titles and in sorting, if a connected source provides them.
- File lists from one or several NAS; episodes mixed in with movies are grouped into series.
- Collections, favorites, and full backup with posters and sources (without keys) in one file.
- Watch history shared between the TV and the phone: continue from the same place.
- Playback in VLC or MX Player, one episode or until the end of the season.
- Downloads from the NAS for offline viewing.

## Data sources

Wikipedia works out of the box and needs no key. No other sources are included. You can add them yourself: Settings → “Add source”, choose a `.json` file and enter a key if the source needs one. The file contains no program code; the format is described in [docs/development.md](docs/development.md#файл-источника) (in Russian).

Sources and keys are stored in the database and kept during updates. Backups include sources without their keys. Each source has its own terms of use, and whoever connects it is responsible for following them.

A title is stored in one language: the one selected when it was filled in.

## Updates

The admin panel checks for a new version once a day. On your own web server, open “About” and click “Update Kinoteka”: `config.php` is kept, and the previous files and a database backup stay in the `backups` folder. The app then offers to update itself from your site.

## Language

- Site and admin panel: the list at the top of the page. The default is `lang` in `config.php`.
- App: Settings → Language.
- Installer: chosen at start.

## License

[GPL-3.0](LICENSE). You are free to use, change and share Kinoteka. Modified versions must be distributed with source code under the same license. Apache, PHP and MariaDB included in the installer come under their own licenses.

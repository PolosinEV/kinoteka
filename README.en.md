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

## Opening the movie folder in File Explorer

On a Windows computer a card has an "Open folder" button, and series also have "Season folder". Do this once on each computer:

1. Click "Set up this computer" under the button and run the downloaded `kinoteka-folder.cmd`. Administrator rights are not needed.
2. Click "Open folder" and allow the browser to open the link.

### What the setup file does

A browser cannot open File Explorer by itself, so Windows has to learn `kinoteka:` links once, much like `mailto:` opens your mail app. `kinoteka-folder.cmd` collects nothing and sends nothing.

**When you run it**, it creates exactly two things, for the current Windows user only:

- the file `%LOCALAPPDATA%\Kinoteka\folder.js`, a copy of the same script;
- the registry key `HKEY_CURRENT_USER\Software\Classes\kinoteka`, which says that this script opens `kinoteka:` links.

**When you click "Open folder"**, Windows passes the path from the link to the script. The script checks that the path is inside the media library and that the folder exists, opens it in File Explorer and exits. It only highlights the movie file and never starts it. It refuses to open any other folder, even if another site supplies the link.

**What it does not do:**

- it does not read your files, passwords, browser history or information about the computer;
- it does not go online and passes nothing to the site or the authors of Kinoteka; the only network access is to your own NAS, to open the folder;
- it does not run in the background or at startup;
- it does not ask for administrator rights or change the settings of your browser, player or other programs.

**Check it yourself.** It is plain text, not a program: open the downloaded file in Notepad before running it. The addresses of your library are in the `ROOTS` line. The file is generated by your own site; its source is [`web/openfolder.php`](web/openfolder.php).

**Why Windows or the browser shows a warning.** They do this for any downloaded script without a paid digital signature. Only run a file downloaded from your own site.

**How to remove it.** Run the file again and choose "No". Or manually, in Command Prompt:

```bat
reg delete HKCU\Software\Classes\kinoteka /f
rd /s /q "%LOCALAPPDATA%\Kinoteka"
```

If the library address changes, download the file again and run it.

## Watching on iPhone and iPad

Open the site in Safari and tap "Watch in VLC" on a movie or an episode. You need the free VLC app from the App Store. Allow it to access the local network on first launch; it asks for the NAS login itself. VLC for iPhone does not remember this password and asks for it every time, even if you save it to the Keychain. To avoid the prompt, you can allow read-only guest access to the movie folder on the NAS; anyone on your home network will then be able to watch the movies. The stopping point is not added to the shared history.

## Updates

The admin panel checks for a new version once a day. On your own web server, open “About” and click “Update Kinoteka”: `config.php` is kept, and the previous files and a database backup stay in the `backups` folder. The app then offers to update itself from your site.

## Language

- Site and admin panel: the list at the top of the page. The default is `lang` in `config.php`.
- App: Settings → Language.
- Installer: chosen at start.

## License

[GPL-3.0](LICENSE). You are free to use, change and share Kinoteka. Modified versions must be distributed with source code under the same license. Apache, PHP and MariaDB included in the installer come under their own licenses.

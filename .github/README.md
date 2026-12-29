![logo](../static/images/logos/home.png)

[🇬🇧 English](README.md) | [ 🇪🇸 Spanish](README_ES.md)

## Introduction

AoWoW is a Database tool for World of Warcraft v3.3.5 (build 12340)

It is based upon the other famous Database tool for WoW, featuring the red smiling rocket.

While the first releases can be found as early as 2008, today it is impossible to say who created this project.

This is a complete rewrite of the serverside php code and update to the clientside javascripts from 2008 to something 2013ish.

I myself take no credit for the clientside scripting, design and layout that these php-scripts cater to.

Also, this project is not meant to be used for commercial puposes of any kind!

## Requirements

- Webserver running PHP ≥ 8.4 including extensions:
  - SimpleXML
  - GD
  - Mysqli
  - mbString
  - fileinfo
  - intl
  - GMP (to log in with AzerothCore accounts)
- MySQL ≥ 5.7.0 OR MariaDB ≥ 10.6.4 OR similar
- [Composer](https://getcomposer.org/download/)
- An AzerothCore world database
- Tools require cmake: Please refer to the individual repositories for detailed information
  - [MPQExtractor](https://github.com/Sarjuuk/MPQExtractor) / [FFmpeg](https://ffmpeg.org/download.html) / [BLPConverter](https://github.com/Sarjuuk/BLPConverter) (optional)
  - WIN users may find it easier to use these alternatives
    - [MPQEditor](http://www.zezula.net/en/mpq/download.html) / [FFmpeg](http://ffmpeg.zeranoe.com/builds/) / [BLPConverter](https://github.com/PatrickCyr/BLPConverter) (optional)

Audio processing may require [lame](https://sourceforge.net/projects/lame/files/lame/3.99/) or [vorbis-tools](https://www.xiph.org/downloads/) (which may require libvorbis (which may require libogg))

On Linux (debian-based) you can install the requirements with the following command:

```bash
apt install php-gd php-xml php-mbstring php-mysql php-intl php-gmp composer -y
```

#### Highly Recommended

- setting the following configuration values on your AzerothCore server will greatly increase the accuracy of spawn points
  > Calculate.Creature.Zone.Area.Data = 1
  > Calculate.Gameoject.Zone.Area.Data = 1

## Install

#### 1. Acquire the required repositories

- `git clone https://github.com/azerothcore/aowow.git aowow`
- `git clone https://github.com/Sarjuuk/MPQExtractor.git MPQExtractor`
- run `composer install` inside the aowow directory

#### 2. Prepare the database

Ensure that the account you are going to use has **full** access on the database AoWoW is going to occupy and ideally only **read** access on the world database you are going to reference.

Import files 01 - 03 from `setup/sql/` in order into the AoWoW database, e.g. `mysql --default-character-set=utf8mb4 -p {your-db-here} < setup/sql/01-db_structure.sql`. The remaining changes in `setup/sql/updates/` are applied by `php aowow --update` (also part of `php aowow --setup`).

**Optional**: with MySQL ≥ 8.4.0 you can also import `setup/sql/04-db_optional_mysql_only.sql` to support fulltext search for zhCN.

AoWoW does not create or change any table in the AzerothCore databases.

To build the whole AoWoW database from an AzerothCore database in one go (as the release workflow does), run `bash setup/generate-db.sh`. It defaults to [acore-docker](https://github.com/azerothcore/acore-docker) on `127.0.0.1:63306`; see the top of the script for the settings you can override.

#### 3. Server created files

See to it, that the web server is able to write the following directories and their children. If they are missing, the setup will create them with appropriate permissions

- `cache/`
- `config/`
- `static/download/`
- `static/widgets/`
- `static/js/`
- `static/uploads/`
- `static/images/wow/`
- `datasets/`

#### 4. Extract the client archives (MPQs)

Extract the following directories from the client archives into `setup/mpqdata/`, while maintaining patch order (base mpq -> patch-mpq: 1 -> 9 -> A -> Z). The required paths are scattered across the archives. Overwrite older files if asked to.

.. for every locale you are going to use:

> \<localeCode>/DBFilesClient/
> \<localeCode>/Interface/WorldMap/
> \<localeCode>/Interface/FrameXML/GlobalStrings.lua

.. once is enough (still apply the localeCode though):

> \<localeCode>/Interface/TalentFrame/
> \<localeCode>/Interface/Icons/
> \<localeCode>/Interface/Spellbook/
> \<localeCode>/Interface/PaperDoll/
> \<localeCode>/Interface/Glues/CharacterCreate/
> \<localeCode>/Interface/Pictures
> \<localeCode>/Interface/PvPRankBadges
> \<localeCode>/Interface/FlavorImages
> \<localeCode>/Interface/Calendar/Holidays/
> \<localeCode>/Sound/

.. optionaly (not used in AoWoW):

> \<localeCode>/Interface/Glues/Loadingscreens/
> \<localeCode>/Interface/Glues/Credits/

**PAY ATTENTION:** you have to create a directory in `setup/mpqdata/` like `enus` (LOWERCASE) containing the data listed above.

For example, you can just copy `Interface` and `DBFilesClient` directory into `setup/mpqdata/enus/` and move `Sound` into `setup/mpqdata/enus`.

You can use MPQExtractor to extract the data, once you installed it succesfully you can use this bash script to make extract the data in the right order.

- [extract.sh](https://gist.github.com/Helias/d9bd7708e28e9e8dcd5274bd2f3b68bc)

#### 5. Reencode the audio files

WAV-files need to be reencoded as `ogg/vorbis` and some MP3s may identify themselves as `application/octet-stream` instead of `audio/mpeg`.

- [example for WIN](https://gist.github.com/Sarjuuk/d77b203f7b71d191509afddabad5fc9f)
- [example for \*nix](https://gist.github.com/Sarjuuk/1f05ef2affe49a7e7ca0fad7b01c081d)

Note: it will take a long time.

#### 6. Run the initial setup from the CLI

`php aowow --setup`.

This should guide you through with minimal input required from your end, but will take some time though, especially compiling the zone-images. Use it to familiarize yourself with the other functions this setup has. Yes, I'm dead serious: _Go read the code!_ It will help you understand how to configure AoWoW and keep it in sync with your world database.

When you've created your admin account you are done.

To let players log in with their AzerothCore game account, configure the auth database and set the account auth mode (`acc_auth_mode`) to `1` (realm) via `php aowow --siteconfig`.

#### 7. Optional: 3D model viewer

NPC, object, item and spell pages can show their model in 3D below Quick Facts, rendered in the browser with WebGL from files converted out of your own client data. Visitors can hide it, and "View in 3D" opens a larger view. It is disabled by default and makes no requests to other sites.

1. Run `php aowow --update` if your install predates the viewer; it adds the `modelviewer_3d` and `modelviewer_url` settings.
2. Also extract these directories from the client archives into `setup/mpqdata/` (or `setup/mpqdata/<localeCode>/`): `Creature/`, `Character/`, `World/`, `Item/ObjectComponents/`, `Item/TextureComponents/` and `Textures/BakedNpcTextures/`.
3. Run `php aowow --build=modelviewer`. It converts the models to `static/modelviewer/models/` and their textures to `static/modelviewer/textures2/` and takes a while, during which the site is in maintenance mode. Add `--force` to convert again.
4. Set `modelviewer_3d` to `1` via `php aowow --siteconfig`.

Pages that are already cached keep their old state until the cache expires, so empty `cache/template/` (or flush memcached) after changing `modelviewer_3d` or running the conversion again.

To serve the model files from another host you control, copy both directories there and set `modelviewer_url` to their base URL (the directory that contains `models/` and `textures2/`). That host must allow cross-origin requests from your AoWoW site (CORS header `Access-Control-Allow-Origin`). AoWoW can't check that host for a model in advance, so with `modelviewer_url` set "View in 3D" stays active on pages without a converted model (rings, trinkets, WMO gameobjects) and shows that no model is available. When `modelviewer_url` is empty, the files are served from `static/modelviewer/` under `STATIC_URL`, which needs the same header if it is on another host.

Models are shown in their resting pose without animations. Humanoid NPCs are shown without their equipment, and gameobjects that are WMOs (large buildings, ships) have no 3D view. Weapons, shields, helmets and shoulders are shown on their own (helmets use the human male model). Other armor is shown worn by a character, with a race and gender picker that defaults to a human male.

Instead of converting the client files, the viewer can load the models from an external ZamModelViewer host, the same approach [Keira3](https://github.com/azerothcore/Keira3) uses. Set `modelviewer_source` to `1`, `modelviewer_ext_script_url` to the URL of the host's `viewer.min.js` and `modelviewer_ext_data_url` to its content path. Both URLs are empty by default, and while either is empty the local files are used. The pages then load Wowhead's ZamModelViewer script from that host, and the script also loads its stylesheet from `wow.zamimg.com`. Such hosts usually have retail data, so when the host has no model for an item's 3.3.5 display ID, the item's retail display ID from the `aowow_items_retail_display` table (filled by the SQL updates) is used instead. With this source no client files need to be extracted, models play their standing animation, an Animation dropdown below the model switches to any other animation the model has, and weapons, helmets and shoulders can also be shown on a character.

## Troubleshooting

**Q: The Page appears white, without any styles.**

- A: The static content is not being displayed. You are either using SSL and AoWoW is unable to detect it or STATIC_HOST is not defined poperly. Either way this can be fixed via config `php aowow --siteconfig`
- Probably you need to modify [10] and [15].
- For example, if your project is in `htdocs/aowow/` (or `/var/www/html/aowow`), hence you visit it with `http://localhost/aowow/`, you should put:

- [10] localhost/aowow
- [15] localhost/aowow/static

**Q: Fatal error: Can't inherit abstract function \<functionName> (previously declared abstract in \<className>) in \<path>**

- A: You are using cache optimization modules for php, that are in confict with each other. (Zend OPcache, XCache, ..) Disable all but one.

**Q: Some generated images appear distorted or have alpha-channel issues.**

- A: Image compression is beyond my understanding, so i am unable to fix these issues within the blpReader.
- BUT you can convert the affected blp file into a png file in the same directory, using the provided BLPConverter.
- AoWoW will priorize png files over blp files.

**Q: How can i get the modelviewer to work?**

- A: You can't anymore. Wowhead switched from Flash to WebGL (as they should) and moved or deleted the old files in the process.

**Q: I'm getting random javascript errors!**

- A: Some server configurations or external services (like Cloudflare) come with modules, that automaticly minify js and css files. Sometimes they break in the process. Disable the module in this case.

**Q: Some search results within the profiler act rather strange. How does it work?**

- A: Whenever you try to view a new character, AoWoW needs to fetch it first. Since the data is structured for the needs of TrinityCore and not for easy viewing, AoWoW needs to save and restructure it locally. To this end, every char request is placed in a queue. While the queue is not empty, a single instance of `prQueue` is run in the background as not to overwhelm the characters database with requests. This also means, some more exotic search queries can't be run agains the characters database and have to use the incomplete/outdated cached profiles of AoWoW.

**Q: Screenshot upload fails, because the file size is too large and/or the subdirectories are visible from the web!**

- A: That's a web server configuration issue. If you are using Apache you may need to [enable the use of .htaccess](http://httpd.apache.org/docs/2.4/de/mod/core.html#allowoverride). Other servers require individual configuration.

**Q: An Item, Quest or NPC i added or edited can't be searched. Why?**

- A: A search is only conducted against the currently used locale. You may have only edited the name field in the base table instead of adding multiple strings into the appropriate \*_locale tables. In this case searches in a non-english locale are run against an empty name field_.

**Q: Failed to connect to database.**

- A: check your file config in `aowow/config/config.php`, if everything is correct, check if your password has **"#"** character contained in the password and replace it with the _encoded (URL) character_ correspondent **"%23"**, do the same for special characters if you still get this error.
- If you do not resolve, try to don't use **"#"** in your password.

**Q: I cannot see the Quick Facts, Console error "Markup.js" not found**

- A: unfortunately sometimes the setup can fail into copy `tools/filegen/templates/Markup.js.in` into `static/js/Markup.js` for permissions reason, as this also other js files can miss, check the permissions issue or copy them manually.

## Thanks

- @mix: for providing the php-script to parse .blp and .dbc into usable images and tables.
- @LordJZ: the wrapper-class for DBSimple; the basic idea for the user-class.
- @kliver: basic implementation of screenshot uploads.
- @Sarjuuk: maintainer of the project.

## Special Thanks

Said website with the red smiling rocket, for providing this beautifull website!

Please do not regard this project as blatant rip-off, rather as "We do really liked your presentation, but since time and content progresses, you are sadly no longer supplying the data we need".

![uses badges](http://forthebadge.com/images/badges/uses-badges.svg)

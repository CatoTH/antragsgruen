Antragsgrün
===========

Antragsgrün is an easy-to-use online tool for NGOs, political parties, and social initiatives to collaboratively discuss resolutions, party platforms, and amendments. It helps to manage candidacies and supports meetings by providing online votings, speaking lists, and many more features.

A number of organisations are using the tool successfully such as the European and German Green Party, Volt Europe, the European Youth Forum and the National Council of German Women's Organizations.
It can be easily adapted to a variety of scenarios.

Core functions:
- Submit motions, proposals and discussion papers online
- Clear amendming process for users and administrators
- Discuss motions
- Draft resolutions
- Votings
- Speaking lists
- Multi-language motions and amendments
- Diverse export options
- Great flexibility - it adapts to a lot of different use cases
- Technically mature, data privacy-friendly
- Accessible, following WCAG AA

Using the hosted version / testing it
-------------------------------------

- German: [https://antragsgruen.de](https://antragsgruen.de/)
- English: [https://motion.tools](https://motion.tools/), [https://discuss.green](https://discuss.green/)
- French, Dutch, Catalan, Spanish and Swedish: [https://discuss.green](https://discuss.green/)

Installation
------------------------------------------

### Using the pre-bundled package

#### Requirements:

- A MySQL (>= 8.0) or MariaDB (>= 10.6) database
- PHP >= 8.3. Recommended: 8.4+. Required packages for Debian / Ubuntu Linux:

```bash
# Using PHP8-packages from [deb.sury.org](https://deb.sury.org/):
apt-get install php8.4 php8.4-cli php8.4-fpm php8.4-intl php8.4-gd php8.4-mysql \
                php8.4-opcache php8.4-curl php8.4-xml php8.4-mbstring php8.4-zip php8.4-iconv
```

- Apache or nginx. Example files are provided here:
  - Example configuration for [nginx](docs/nginx.sample.conf)
  - Example configuration for [apache](docs/apache.sample.conf)

#### Installation:

- Download the [latest ZIP/BZIP2-package of Antragsgrün](https://github.com/CatoTH/antragsgruen/releases/latest).
- Extract the contents into your web folder
- Access the "antragsgruen/"-folder of your web server, e.g. if you have extracted the package into the web root of your host named www.example.org/, then access www.example.org/antragsgruen/
- Use the web-based installer to configure the database and further settings

### From the sources

Install the sources and dependencies from the repository:

```bash
git clone https://github.com/CatoTH/antragsgruen.git
cd antragsgruen
curl -sS https://getcomposer.org/installer | php
./composer.phar install --prefer-dist
pnpm install
pnpm run build
rm -Rf local/cdn/dev && docs/create-static-resources.php dev
```

If [pnpm](https://pnpm.io) is not installed, you can either install it by `brew install pnpm` (macOS), `npm install -g pnpm` (NPM-based) or use the `pnpm-helper` image (Docker), as described in [Developing with Docker Compose](https://github.com/CatoTH/antragsgruen#developing-with-docker-compose).

If you want to use the web-based installer (recommended):

```bash
touch config/INSTALLING
```

If you don't want to use the web-based installer:

```bash
cp config/config.template.json config/config.json
vi config/config.json # you're on your own now :-)
```

Set the permissions (example for Debian Linux):

```bash
sudo chown -R www-data:www-data web/assets
sudo chown -R www-data:www-data runtime
sudo chown -R www-data:www-data config #Can be skipped if you don't use the Installer
```

### Using the Docker Image

A Docker Image is provided on:
- [Docker Hub: tobiashoessl/antragsgruen](https://hub.docker.com/repository/docker/tobiashoessl/antragsgruen/general)
- [Github GHCR: ghcr.io/catoth/antragsgruen](https://github.com/CatoTH/antragsgruen/pkgs/container/antragsgruen)

It comes in two flavors:
- `full` (default) contains everything, including better PDF generation (Weasyprint) and tools for image processing (for uploading applications).
- `minimal` contains everything, but without these extra tools. The image is therefore significantly smaller, but some functionality will be missing.

Tagging conventions are:
- `latest` points to the most recent **Release*, in `full` flavor.
- `latest-minimal` points to the most recent **Release**, in `minimal` flavor.
- Each release gets two version-specific tags. 4.17.0, for example, receives `4.17.0-full` and `4.17.0-minimal`.
- Git-Tags can get their own Docker images, using the same tag as on git (minus leading `v`). Git-Tags do not set the `latest`/`latest-minimal` tags. This is used to provide interim releases on request for customers.

A sample on how to use it can be seen in the bundles [docker-compose.yml](docker-compose.yml).

Usage for first-time installation:
```shell
cp .env.example .env
echo "\n# Application Secret\nRANDOM_SEED=$(openssl rand -base64 32)" >> .env # One time initialization of a local secret key
docker compose start
docker exec antragsgruen-web-1 /root/enable-installer.sh # To enable the install mode
```

After this, http://localhost:12380/ should show the installer. The database connection is pre-configured in to use the MariaDB in the Docker-Compose.yml, so no need to change it.

To update to a newer version of Antragsgrün, remove the image and pull the `latest` tag:

```shell
docker compose down
docker image rm tobiashoessl/antragsgruen:latest
docker compose up
docker exec -it antragsgruen-web-1 /var/www/html/yii migrate # To perform potential database updates.
```

#### Caution: Docker and Environment Variables

While it is possible to configure Docker-based Antragsgrün through environment variables, when using the Web-based installer as described here, some configuration will still be stored in a local configuration file (`config/config.json`).

Most crucially, a random key is created, saved in this file and used to hash security-related information like passwords. It is therefore mandatory to not store this file in the *container*, but a *volume*! The default [docker-compose.yml](docker-compose.yml) achieves this by using the whole `config` directory as volume. Alternatively, this key can be set up through environment variables manually.

#### Alternative Docker Image

[Jugendpresse Deutschland e.V.](https://www.jugendpresse.de) developed a container image, which is now maintained as an open source / collaborative project at [github.com/devops-ansible/docker-antragsgruen](https://github.com/devops-ansible/docker-antragsgruen).

The repository is maintained to run its workflows once a week to build the `devopsansiblede/antragsgruen` image.  
The latest contents of the `master` branch will result in a `dev_YYYYMMDD-HHII` image-tag with the build date and time mentioned as well as the `development` image-tag.  
The actual (new) releases by git tags in the official [Motiontool repository](https://github.com/CatoTH/antragsgruen) are built into images as well. They result in the tags `latest` being the latest (highest) released version, and semantic version partials mapping the corresponding versions, so `vA.B.C` is the current patch level version, `vA.B` is the latest released patch of the minor version, and `vA` is the latest released patch of the major version.

You can find the container images published on [DockerHub](https://hub.docker.com/repository/docker/devopsansiblede/antragsgruen).

## Updating

### Using the web-based updater

Site administrators of an installation will see an Update-Box on the right side of the administration page of a consultation. The box indicates if an update is available. If so, you can switch the whole installation into Update mode. While the update mode is active, the whole site will not be available to other users.

Once the update mode is active, the ``/update.php`` script will be available to the site administrator. Here, the update can be performed in two to three steps:

- Download the update file
- Install the new files
- Apply database updates (this is usually only necessary when upgrading to a new minor version, e.g. from 3.9 to 3.10.)

Before using the updater, it is generally a good idea to back up all files and especially the database.

If you encounter any problem using the web-based updater, please consult the [Update Troubleshooting FAQ](docs/update-troubleshooting.md).

### Using the pre-bundled package

- Download the latest package of Antragsgrün (see "Installation")
- Extract the files to your web folder, overwriting all existing files. The configuration (in config/config.json) will not be affected by this.
- Remove the ``config/INSTALLING`` file
- If you have shell access to your server: execute ``./yii migrate`` on the command line to apply database changes
- If you don't have shell access to your server: please refer to [UPGRADING.md](docs/UPGRADING.md) on how to upgrade your database

### Installing from the git repository

A bash script that performs `git pull` for the current branch, installs dependencies, compiles assets and performs database migrations can be found here:

[docs/update-repository.sh](docs/update-repository.sh)

## PDF-Rendering

Generating PDFs is performed by the PHP-Library [TCPDF](https://github.com/tecnickcom/tcpdf) by default.
In some cases, nicer and easier to customize PDFs can be generated though by using a separate command line tool to generate them. They need to be set up and configured by hand on the server though.

### Weasyprint-based PDF-rendering

As an optional alternative way to create PDFs that are slightly more aesthetically pleasing, Antragsgrün supports using [Weasyprint](https://weasyprint.org) as a rendering backend. This needs to be installed on the command line. Also, the [qpdf](https://github.com/qpdf/qpdf) command line tool is necessary, to improve compatibility of the generated PDF files.

When using the docker image, the `full` image variant comes preconfigured with Weasyprint. When using the regular way (downloading the source code or zip/bz2-bundle), it needs to be installed on the system by hand:

Variant 1, for a Linux distribution with a reasonably recent version of Weasyprint (60+):
```bash
apt-get install weasyprint qpdf
```

Variant 2, installation using pip (requires Python 3 including VirtualEnv support):
```bash
python3 -m venv venv
source venv/bin/activate
pip install weasyprint
weasyprint --info
```
(Refer to: https://doc.courtbouillon.org/weasyprint/stable/first_steps.html#linux)

Add the following settings to your config.json (and adapt them to your needs):

```json
{
    "weasyprintPath": "/usr/bin/weasyprint",
    "qpdfPath": "/usr/bin/qpdf"
}
```

## Deployment and Performance Optimization

### Setting Super-Admins

Super-Admins are administrators with some additional set of privileges not available to regular site administrators:
- They can modify the user data of registered users (setting the name, organization and a new password).
- They can download and install new versions of Antragsgrün and set the whole site into maintenance mode.
- On Multisite installations, they are automatically set as administrator for every site.

The list of super-admins cannot (on purpose) be changed using the Web-UI,
but has to be manually changed in the `config/config.json` by adding and removing the user IDs in the `adminUserIds` array.

### Securing Accounts

Antragsgrün comes with built-in support for protecting user accounts from brute-force accounts. By default:
- A CAPTCHA needs to be solved after three unsuccessful login attempts for every further login attempt.
- Users can opt in to protect their accounts using a second factor authentication app (TOTP).

#### Configuring the CAPTCHA

The default behavior of the CAPTCHA can be modified in the `config.json`:
- The `mode` indicates when a CAPTCHA is shown. The default  `throttle` requires it after three unsuccessful attempts, balancing security with trying not to bother users too much. `always` always requires entering a CAPTCHA, `never` disables it entirely.
- `difficulty` defaults to `normal`, which should be solvable by most users. To make it easier (no distortion of image), set it to `easy`.
- `ignoredIps` is a list of IP addresses that will never receive a CAPTCHA. This is often necessary on conventions where all delegates are sharing one WiFi IP address and unsuccessful login attempts of one delegate would otherwise trigger CAPTCHA-behavior for all others.

```json
{
    "captcha": {
        "mode": "always", // Options: "never", "throttle", "always"
        "ignoredIps": [
            "127.0.0.1",
            "::1"
        ],
        "difficulty": "easy" // Options: "easy", "normal"
    }
}
```

#### Configuring / Enforcing 2FA

By default, users have the option to secure their account with a TOTP-based second factor (supported by many apps like Authy, Google Authenticator, FreeOTP or password managers). Super-Admins can change this behavior on an *per-user-basis*:
- Setting a second factor can be enforced.
- Setting a second factor can be disabled (changing passwords can be prevented too, e.g. for accounts meant to be shared).
- A second factor can be removed, e.g. if the user lost access to their 2FA-app.

#### Integration Single-Sign-On-Providers

The user administration of Antragsgrün can be connected to a SSO provider, for example using SAML. However, this is not part of the core distribution, as the requirements are typically too organization-specific.

### ImageMagick

To resize uploaded images in applications on the server side, and to enable uploading PDFs as images, ImageMagick needs to be installed as command line tool:
- Install the packages. On Debian-based systems, `apt-get install imagemagick` should do the trick.
- Make sure PDF operations are allowed. On Debian-based systems, check the file `/etc/ImageMagick-6/policy.xml` and comment out `<policy domain="coder" rights="none" pattern="PDF" />` if necessary.
- Set the path to the binary in `imageMagickPath` in `config/config.json`.

### Multisite-Mode

There are two ways to deploy multiple sites using one codebase, each site allowing multiple consultations. However, both of them are non-trivial.

#### Using a completely separate configuration and database

If you want to use two completely different databases, or a different set of active plugins, you can create a separate ``config.json`` for each installation and name them like ``config.db1.json``, ``config.db2.json``, etc. Which one is used on a request depends on the environment variable ``ANTRAGSGRUEN_CONFIG``that is provided to the PHP process. For example, to use ``config.db1.json`` on the hostname ``db1.antragsgruen.local`` on Apache, you can use the following line in the Apache configuration:

``SetEnvIf Host "db1.antragsgruen.local" ANTRAGSGRUEN_CONFIG=/var/www/antragsgruen/config/config.db1.json``

For command line commands, you can set this variable like this:

``ANTRAGSGRUEN_CONFIG=/var/www/antragsgruen/config/config.db1.json ./yii database/migrate``

#### Using the same database, plugin configuration and a site manager

[Antragsgruen.de](https://antragsgruen.de/) uses a site manager module on the home page that allows users to create their own sites using a web form. This is done using the ``multisideMode`` and a plugin for the site manager. Relevant entries in the ``config.json`` for this are:

```json
{
    "multisiteMode": true,
    "siteSubdomain": null,
    "domainPlain": "https://antragsgruen.de/",
    "domainSubdomain": "https://<subdomain:[\\w_-]+>.antragsgruen.de/",
    "plugins": ["antragsgruen_sites"]
}
```

Instead of "antragsgruen_sites", a custom plugin managing the authentication and authorization process and providing the custom home page is necessary for this use case. The default manager [antragsgruen_sites](plugins/antragsgruen_sites/) can be used as an example for this


### Deployment using Environment Variables (Docker, Kubernetes)

Instead of configuring Antragsgrün via the traditional `config.json` file, it is also possible to provide most of the supported settings using environment variables.

Please refer to the [Environment Variables Documentation](./docs/environment-variables.md) for more information.

### Integrating a CDN for Static Assets

Integrating a CDN consists of two steps (when using the source version). First, configure it in your `config.json` (or the `RESOURCE_BASE` environment variable):
```
{
    "resourceBase": "https://cdn.motion.tools/{CDN_TAG}/"
}
```

`CDN_TAG` identifies a subdirectory on your CDN, which, if provided, needs to match what will be set in the next step.

Then, to create an uploadable bundle and a local manifest about dependencies between JS Modules:
```shell
docs/create-static-resources.php choose-a-cdn-subdirectory
rsync --progress -a -v local/cdn/ your-subdirectory
```

Hint: If a CDN / A absolute URL is set as `resourceBase` AND Antragsgrün is installed in a subdirectory of the domain, it is required to also set the `updaterBase` in `config.json`, pointing to the relative directory of the updater.php script.

### Increasing performance by caching in Redis

Redis can be used to cache the changes in amendments, user sessions, and many other aspects of the site. To enable redis, simply add a `redis` configuration key to the `config.json` and point it to your setup:

Add the following settings to your `config.json` (and adapt them to your needs):
```json
{
    "redis": {
        "hostname": "localhost",
        "port": 6379,
        "database": 0,
        "password": "mysecret" // optional
    }
}
```

### OpenTelemetry Integration

OpenTelemetry-Observability requires the PHP OpenTelemetry extension installed, and, optionally (required for PHP 8.5 at the moment) the `protobuf` extension (see the sample [Dockerfile](docker/php/Dockerfile).

Then the libraries:
```shell
composer require open-telemetry/sdk open-telemetry/exporter-otlp open-telemetry/opentelemetry-auto-pdo open-telemetry/opentelemetry-auto-curl open-telemetry/opentelemetry-auto-guzzle php-http/guzzle7-adapter
```

OpenTelemetry could be configured through the `php.ini`, but will practically rather be configured using environment variables. A very simple sample for this is provided in the [docker-compose.development.yml](docker-compose.development.yml).

If you are running the [docker-compose.development.yml](docker-compose.development.yml) for development, a sample collector is included, accessible through http://localhost:55679/debug/tracez .

### Client-Side (JavaScrípt) Error Tracking

Error Tracking for Client-Side errors can be enabled, either to a local log file, or via OpenTelemetry. To log to a local file `/var/log/antragsgruen/js_error.log`, use:
```json
{
    "jsErrorTracking": "file:///var/log/antragsgruen/js_error.log"
}
```

If configuring Antragsgrün [using environment variables](./docs/environment-variables.md) instead, use the variable `JS_ERROR_TRACKING`.
To use OpenTelemetry instead of a local log file, simply set the setting to `otel://js.error`.

### Enable background job processing

Some processes that are potentially blocking or long-running can be executed as background jobs, by using a permanently running worker-job that executes these jobs asynchronously.

The following example on how to run the background job processor uses [Supervisord](http://supervisord.org), but it is just as possible running it via any other process manager or using docker (as illustrated in [docker-compose.development.yml](./docker-compose.development.yml)).
- Copy [supervisor.conf](docs/supervisor.conf) to your supervisord configuration directory, modify it to your needs, and run it.
- Create an API key for the health checks (optional) and its hash (via `password_encode($password, PASSWORD_DEFAULT)`).
- Enable background jobs by adding the following settings to your `config.json`.
- Set up a cronjob to clean the database at least once a day by executing `yii background-job/cleanup`.

```json
{
    "backgroundJobs": {
        "notifications": true,
        "sectionAutofill": true
    },
    "healthCheckKey": "$2y$12$...."
}
```

If configuring Antragsgrün [using environment variables](./docs/environment-variables.md) instead, use the variables `BACKGROUND_JOBS_NOTIFICATIONS`, `BACKGROUND_JOBS_SECTION_AUTOFILL`, and `HEALTH_CHECK_KEY`.

Each of these can be enabled independently. Currently, this affects the sending of e-mails (`notifications`) and auto-filling empty motion/amendment sections, e.g. via translation (`sectionAutofill`, see [Multi-language Support](#multi-language-support)).

### File-based View Caching (very large consultations)

Antragsgrün already does a decent amount of caching by default, and even more when enabling Redis. An even more aggressive caching mode that caches some fully rendered HTML pages and PDFs can be enabled by enabling the following option in the `config.json`:

```json
{
    "viewCacheFilePath": "/tmp/some-viewcache-directory/"
}
```

Note that this might in some edge case lead to old information being shown and is only meant as a last resort if hundreds to thousands of users are accessing large motions in parallel.

As a rule of thumb, this setting should be considered if you expect close to 1.000 motions and amendments or more in one consultation.

### JWT Key Signing

Some of the more advanced features of Antragsgrün need JWT signing set up. Right now, this is only the integration of the Live Server. Authentication for the REST API uses it when available, but falls back to an alternative way otherwise.

First, a Public/Private key pair used for JWT authentication needs to be generated:
```shell
ssh-keygen -t rsa -b 4096 -m PEM -f bundle.pem
openssl rsa -in bundle.pem -pubout -outform PEM -out public.key
openssl pkcs8 -topk8 -inform PEM -outform PEM -in bundle.pem -out private.key -nocrypt
```


Move the keys to a safe place and point the `jwtPrivateKey` and `jwtPublicKey` parameter in `config.json` to its absolute location, like:
```json
{
    "jwtPrivateKey": "/var/www/antragsgruen/config/private.key",
    "jwtPublicKey": "/var/www/antragsgruen/config/public.key",
}
```

If configuring Antragsgrün [using environment variables](./docs/environment-variables.md) instead, use the variable `JWT_PUBLIC_KEY` and `JWT_PRIVATE_KEY`. Two ways of configuring it are available:
- Providing the link to the path, either in `/var/www/antragsgruen/config/private.key` or `file:///var/www/antragsgruen/config/private.key` format.
- Providing the key itself in the environment variables, starting with `-----BEGIN PUBLIC KEY-----` / `-----BEGIN PRIVATE KEY-----`.

### Enabling the Live Server

The optional [Live Server](https://github.com/CatoTH/antragsgruen-live) can be installed to enable live updates for the speaking lists, the votings and the "Currently debated" widget. Without it, those widgets poll the REST API instead; both ways are described in [Live Data](./docs/technical/live-data.md).

As a prerequisite, JWT Signing needs to be enabled (see above). Then, the location of the RabbitMQ server, the credentials of the management API and the name of the exchange needs to configured, along with the absolute URI of the Websocket endpoint the Live Server exposes:

```json5
{
    "live": {
        "installationId": "std", // The ID identifying this installation at the Live Server
        "wsUri": "ws://localhost:8080/websocket", // The full URI of the websocket endpoint of the Live Server
        "stompJsUri": "http://localhost:8080/stomp.umd.min.js", // The full URI of a hosted StompJS library
        "rabbitMqUri": "http://localhost:15672", // Base URI to the REST API of RabbitMQ
        "rabbitMqExchangeName": "antragsgruen-exchange", // Created by the Live Server
        "rabbitMqUsername": "guest", // Default username of RabbitMQ
        "rabbitMqPassword": "guest" // Default password of RabbitMQ
    }
}
```

### Polling intervals

Wherever no Live Server is reachable, the widgets ask the REST API for the current state at a fixed interval. How often that is can be set per data channel, to trade the delay of an update against the load a large event causes:

```json5
{
    "polling": {
        "user/speech": 5000, // How often a participant's speaking list is loaded, in milliseconds
        "admin/speech": 1000,
        "user/debate": 5000,
        "user/voting": 5000,
        "admin/voting": 2000
    }
}
```

Every channel that is not listed uses its default (see [Live Data](./docs/technical/live-data.md), which also lists the equivalent `POLLING_INTERVAL_*` environment variables). A configured interval is binding: widgets that ask for faster updates - the fullscreen projector does - do not get them.

Developing
----------

### Technical considerations & Long-Term Plans

- PHP version support: Antragsgrün supports PHP versions until its [end of life](https://www.php.net/supported-versions.php) (that is, if PHP 8.3 is supported until end 2027, the first major version of Antragsgrün of 2028 will drop support for PHP 8.3).
- CI installs the latest available PHP patch release for each configured minor version, including when the runner has an older patch preinstalled. Installations should also keep PHP updated with the latest security patches; updating CI does not update deployed servers or containers.
- PHP Framework: [Yii2](https://www.yiiframework.com/) is used. Long term, most parts should be step by step [migrated to Symfony](docs/technical/symfony-migration.md).
- Testing Framework: The Codeception/Selenium based acceptance tests should be replaced by Playwright.
- JavaScript: Good old [JQuery](https://jquery.com/) is used for simple interactions, though gradually replaced by standard JavaScript. ECMAScript Modules are used as module system. For more complex widgets like voting, speaking lists or amendment merging, [Vue.JS](https://vuejs.org/) is used. There is no plan to redesign Antragsgrün into being a Single-Page-App.
- CSS: The current SASS/SCSS compilation will stay for at least through 2027 without bigger changes. Afterwards, once browser compatibility in particular for CSS Nesting is good enough (>95%), we might switch to native CSS.
- REST API: All major operations should become available using the REST API.

### Developing with Docker Compose

[docker-compose.development.yml](docker-compose.development.yml) provides a basic docker setup to run Antragsgrün in Development mode.

It requires the dependencies (composer, pnpm) to be run on the host system and initialized (see "Compiling from source").

Then, you can run:
```shell
echo "RANDOM_SEED=$(openssl rand -base64 32)" > .env # One time initialization of a local secret key
touch config/DEBUG # optional, to enable debug mode
docker compose -f docker-compose.development.yml --profile pnpm-helper up
docker exec -it -e INSTALL_OPENTELEMETRY=true antragsgruen-web-1 /var/www/antragsgruen/docker/initialize-development-environment.sh
```

After that, the following URL should be accessible:
- http://localhost:12380/

Test credentials:

| Username                  | Password      | Description                         |
| ------------------------- | ------------- | ----------------------------------- |
| testadmin@example.org     | testadmin     | Admin for the site                  |
| testuser@example.org      | testuser      | Regular user without privileges     |
| proposaladmin@example.org | proposaladmin | Allowed to edit proposed procedures |

When working with compiled web assets and not having PNPM installed locally, you can use the Node containers.

Installing dependencies:
```shell
docker exec antragsgruen-pnpm-helper-1 pnpm ci
```

To run the watcher that compiles SCSS and Vue.JS files, use:
```shell
docker compose -f docker-compose.development.yml --profile pnpm-helper --profile vite-watch up
```

The embedded sample OpenTelemetry Collector is reachable under:
- http://localhost:55679/debug/tracez

### Compiling from source

You can enable debug mode by creating an empty file config/DEBUG.

The JavaScript- and CSS-Files are compiled using [Vite](https://vitejs.dev/):
```bash
pnpm install # Installs all required packages

pnpm run build # Compiles the regular JS/CSS-files
pnpm run watch # Listens for changes in JS/CSS-files and compiles them immediately
```

After updating the source code from git, do:
```bash
./composer.phar install
./yii migrate
pnpm run build
```


### Updating PDF.JS

```shell
docs/update-pdfjs.php            # latest release
docs/update-pdfjs.php 6.5.438    # a specific release
pnpm run build                   # minifies the scripts
```

The script downloads the legacy build of the [release](https://github.com/mozilla/pdf.js/releases) and copies it unmodified (only `*.mjs` is renamed to `*.js`, as many web servers do not serve `.mjs` with a JavaScript MIME type):
* The scripts go to `web_src/pdfjs-viewer/`, which is not part of the distribution. `pnpm run build` minifies them into `web/js/pdfjs-viewer/` (see `assets/vite/pdfjs-viewer-plugin.js`).
* All other resources (CSS, images, locales, fonts, ...) go directly to `web/js/pdfjs-viewer/build` and `web/js/pdfjs-viewer/web`.

It also regenerates `views/motion/pdf_embed.php` from the release's `viewer.html`.

Antragsgrün-specific changes live in separate files that are not touched by the update. After an update, check that the CSS variables and viewer options they set still exist in the new release:
* `web/js/pdfjs-viewer/antragsgruen.css` (colors, hidden buttons for printing / saving / opening files)
* `web/js/pdfjs-viewer/antragsgruen.js` (resource URLs and viewer options, e.g. disabled editing)
* `web/js/pdfjs-viewer/antragsgruen-restrictions.js` (blocked keyboard shortcuts and file drag & drop)

### Updating tc-lib-pdf fonts

```shell
make -C vendor/tecnickcom/tc-lib-pdf-font deps fonts
cp -a vendor/tecnickcom/tc-lib-pdf-font/target/fonts assets/tc-lib-pdf-fonts
```

### Accessibility

The goal is to comply with both WCAG 2.0 AA and BITV2.0.

Testing is currently done the following ways:

- Ensuring that all functionality is accessible with the keyboard.
- Screenreader functionality is currently tested using VoiceOver.
- For validation, [Pa11y](https://pa11y.org/) and the Mozilla Firefox accessibility validation is used. **Known limitations** here are the inaccurate contrast checking for gradients in headlines and buttons. Firefox checks them correctly. For Firefox, the main limitation is that it inaccurately classifies elements as interactive that have a `$(element).on("click", ".subselecor", handler)`-listener that is actually targeted to dynamic child elements.

Known limitations:

- Reordering objects (like agenda items) does not work yet using the keyboard
- When developer mode is activated, the debug bar produces several accessibility issues

## Multi-language Support

Antragsgrün can hold the actual content of motions and amendments - titles, texts, reasons, ... - in several languages at once, so a single consultation can be run for a multi-lingual audience. This is different from the [custom language variants](#custom-language-variants-as-plugin) below, which only translate Antragsgrün's own user interface (menus, buttons, e-mails), not the content that submitters write.

- Enable it and choose the available languages under **Settings → Multi-language support**. This is a site-wide setting, not a per-consultation one. With fewer than two languages selected (the default), Antragsgrün behaves exactly as before - no picker, no extra fields.
- Once enabled, each section of a motion type (title, text, ...) can be assigned a language; sections meant to be translations of each other share a free-text "grouping" identifier. Motion types created from the built-in templates automatically get one section per language, correctly grouped.
- Submitters only see and fill in the fields for their own, currently selected language; administrators see and can edit every language at once.
- Readers get a small language picker (flag icons) in the navigation bar. If a section has no content yet in the reader's language, another available language is shown instead, together with a clearly visible notice.
- The Plugin-Architecture supports automatic translations of motions and amendments. For a reference implementation using automatic translation using Anthropic's Claude API, see the [`plugins/translation_claude`](plugins/translation_claude).
- More Details are under [docs/multilanguage.md](docs/multilanguage.md)

## Plugins

* Each plugin has a directory under [plugins/](plugins/). It requires at least a ``Module.php`` which inherits from [ModuleBase.php](plugins/ModuleBase.php).
* Custom URLs can be defined in the Modules.php, the corresponding controllers are in the ``controller``-subdirectory, the views in ``views``, custom commands need to be in a ``commands``-directory.
* Each plugin has a unique ID that is equivalent to the name of the directory. To activate a plugin, the ID has to be added to the ``plugins``-list in the ``config.json``:

```json
{
    "plugins": [
        "mylayoutPlugin",
        "someExtraBehavior"
    ]
}
```

### Custom themes as plugin

The most frequent use case for plugins is custom themes / layouts. You can develop a custom theme using SASS/SCSS for Antragsgrün using the following steps:

- Create a directory for the plugin with a ``Module.php`` and ``Assets.php``. If your directory / plugin ID is ``mylayout``, the namespace of these classes needs to be ``app\plugins\mylayout``.
- The ``Module.php`` needs the static method ``getProvidedLayout`` that returns the asset bundle. See the [gruen_ci](plugins/gruen_ci/Module.php) for examples.
- Create a file ```plugins/mylayout/assets/mylayout.scss```. Again, use the existing plugins as an example to get the imports right.
- Adapt the SCSS variables and add custom styles
- Run ```pnpm run build``` to compile the SCSS into CSS
- Activate the plugin as said above.
- Now, you can choose your new theme in the consultation settings

A hint regarding the AGPL license and themes: custom stylesheets and images and changes to the standard stylesheets of
Antragsgrün do not have to be redistributed under an AGPL license like other changes to the Antragsgrün codebase.

### Custom language variants as plugin

Every single message in the user interface can be modified using the web-based translation tool, without having to use plugins. Just log in as admin and go to Settings -> Edit the language.

On larger setups, there might be a need to share language variants between different consultations or installations. In that case, it is possible to define language variants as plugin:

- Create a directory for the plugin with a ``Module.php`` and ``Assets.php``. If your directory / plugin ID is ``mylayout``, the namespace of these classes needs to be ``app\plugins\mylayout``.
- The ``Module.php`` needs the static method ``getProvidedMessagesForLanguage`` that returns the languages that the plugin returns translations / adaptions for.
- The plugin needs the directory `messages/[language]` with the appropriate overrides, e.g. `messages/en/motion.php`.
- Now this language variant is selectable in the "Edit the language"-settings-page.

## REST-API

A REST API is under development for Antragsgrün, used both by the frontend as well as external apps. It does not cover all functionality of Antragsgrün though and is extended based on demand.

Unauthenticated access to the API is disabled by default and can be enabled under "Settings" -> "Appearance and components of this site" -> "Enable the REST-API".

All endpoints of the API are located under `/rest`. An OpenAPI-based description of the API can be found at [docs/openapi.yaml](docs/openapi.yaml). A [SwaggerUI](https://swagger.io/tools/swagger-ui/)-based viewer of the documentation can be installed by uploading the [swagger_ui](plugins/swagger_ui) plugin to `/plugins/` and adding it to the list of plugins in `config/config.json`.

The PHP DTOs used to create the response are (for newer endpoints) automatically generated from the OpenAPI specification. So to add properties or classes, the flow is:
- Make the necessary changes to [docs/openapi.yaml](docs/openapi.yaml)
- Run the [DTO Generator](docs/openapi-generate-dtos.php) (see its own documentation on how to do so)
- Check that the generated DTOs are correctly generated under [models/api](models/api)

## Testing

### Codecept (acceptance & unit test)

#### Installation

* Create a separate (MySQL/MariaDB-)database for testing (`antragsgruen_tests`)
* Set up the configuration file: ```
cp config/config_tests.template.json config/config_tests.json && vi config/config_tests.json```
* Download [ChromeDriver](https://googlechromelabs.github.io/chrome-for-testing/) (either the matching ChromeDriver for your already installed Chrome or the full Chrome Bundle) and move it into any path.
* Download the [Selenium Server (Grid)](https://www.selenium.dev/downloads/)
* Copy the [docs/selenium-antragsgruen.toml](docs/selenium-antragsgruen.toml) to the directory that has the downloaded JAR and set the correct path to the ChromeDriver binary in it.
* For the automated HTML validation, Java needs to be installed and the vnu.jar file from the [Nu Html Checker](https://validator.github.io/validator/) located at /usr/local/bin/vnu.jar.
* For the automated accessibility validation, [Pa11y](https://pa11y.org/) needs to be installed. (is done by ``pnpm install``)
* The host name ``test.antragsgruen.test`` must point to localhost (by adding an entry to /etc/hosts) and a VirtualHost in your Apache/Nginx-Configuration pointing to the ``web/``-directory of this installation has to be configured. If another host name is to be used, it has to be changed in the [config/TEST_DOMAIN](config/TEST_DOMAIN) and [tests/acceptance.suite.yml](tests/acceptance.suite.yml).

#### Running

* Start Selenium:
```java -jar selenium-server-4.40.0.jar standalone --config selenium-antragsgruen.toml```
* Run all acceptance tests:
```vendor/bin/codecept run Acceptance```
* Run all unit tests:
```vendor/bin/codecept run Unit```
* Run unit tests without a database:
```vendor/bin/codecept run Unit --skip-group=database```
* Run a single acceptance-test: 
```vendor/bin/codecept run Acceptance motions/CreateCept```

### phpstan

When running phpstan locally, set up optional libraries before running phpstan:

```bash
composer install --prefer-dist --no-progress --no-interaction --working-dir=.github/phpstan
```

1. Before changing code, generate a baseline.

```bash
php -d memory_limit=1G vendor/bin/phpstan.phar analyse --configuration=phpstan.neon --generate-baseline
```

Suggested output: `[OK] Baseline generated with 123 errors.`

2. Verify that your changes do not introduce new problems.

```bash
php -d memory_limit=1G vendor/bin/phpstan.phar analyse --configuration=phpstan.use-baseline.neon
```

Suggested output: `[OK] No errors`

Reporting security issues
-------------------------

If you found a security problem with Antragsgrün, please report it to: tobias@hoessl.eu. If you want to encrypt the mail, you can use this [PGP-Key](https://www.hoessl.eu/PGP-Key-tobias-hoessl-eu-99C2D2A2.txt).


[![Yii2](https://img.shields.io/badge/Powered_by-Yii_Framework-green.svg?style=flat)](https://www.yiiframework.com/)

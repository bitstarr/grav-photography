# Selastian Laube photography website

## Installation

To get up and running:

````
make install
````

For local development I use ddev:

```
ddev start
```

### What install does

* Download and extract the latest grav
* Remove unneccesary stuff from the download
* Move the downloaded grav to root directory, so its also your webroot
* Install Plugins and themes defined in ``user/.dependencies``
* Upgrade grav and its plugins and themes, just to be sure

## CLI commands for convinience:

| command | function |
|---|---|
| `make install` | install everything to run the project |
| `make update` | update grav and plugins to latest stable version |
| `make clear` | clear cache |

### Theme/frontend specific

| command | function |
|---|---|
| `make favicon` | bring favicons in place (for live enviroment) |
| `make themeinit` | install dependencies for theme builds |
| `make watch` | development mode |
| `make lint` | lint frontend code |
| `make build` | build frontend code for release |
| `make jsmin` | quick build of js for release |
| `make cssmin` | quick build of css for release |

You can remove these from the `Makefile` if you don't use the chassis themes or modify it to your liking.

## A word on AI usage

I wanted to start this project for a long time. Especially with the changes in grav's admin-2/admin-next, I sometimes get stuck. Since I'm more a front-of-the-frontend developer, I used the help of AI in order to do the backend side of things and creating rough starting points for blueprints or templates.

It never worked unattended and got only narrowly defined tasks (After all, I wanted less work, not more).

I checked every suggestion and corrected things to fit my style and understanding. Without the help of the word guessing robot parrot, I would have taken way longer.
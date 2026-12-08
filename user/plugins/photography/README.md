# Photography Plugin

The **Photography** Plugin is an extension for [Grav CMS](https://github.com/getgrav/grav).

It provides the backbone of a photography portfolio: photos and albums as Flex Objects, EXIF import, and routing for photo and album detail pages. Templates come from the theme.

## Requirements

* Grav 2.0+, PHP 8.3+
* Flex Objects plugin
* PHP `exif` extension (optional, without it no EXIF is read)
* API plugin and Admin2, for the photo picker in the album editor

## Installation

Copy the plugin to `user/plugins/photography`.

## Configuration

Copy `user/plugins/photography/photography.yaml` to `user/config/plugins/photography.yaml` and edit that copy.

```yaml
enabled: true
auto_title_date_format: 'Y-m-d H:i'   # PHP date() format for automatic photo titles
```

## Data

**Photos** are stored one folder per photo in `user/data/photos/<key>/`: `photo.yaml`, the master image (JPEG, PNG, WebP or TIFF) and an optional RAW file. Only photos with `published` enabled are shown on the site.

**Albums** are stored as `user/data/albums/<key>.yaml`. An album only references photo keys:

* `photos`: ordered list of photo keys
* `cover`: optional photo key, defaults to the first photo
* `slug`: URL segment, generated from the title if empty and made unique on save

Methods for templates:

* `album.getPhotos()`: published photos in album order
* `album.getCover()`: cover photo
* `album.getTranslated('title')`, `photo.getTranslated('description')`: see Translations

## Detail pages

The plugin routes `/<listing>/<photo key>` and `/<listing>/<album slug>`. You need a listing page with a hidden child page that serves as the template for the detail page:

```
pages/02.photos/photos.en.md       flex: { router: photos, directory: photos }
pages/02.photos/photo/photo.md     routable: false, visible: false
pages/03.collections/collections.en.md   flex: { router: albums, directory: albums }
pages/03.collections/album/album.md      routable: false, visible: false
```

The child page has to be named `photo` or `album`. Its template gets the routed object as the Twig variable `photo` or `album`. Unknown or unpublished keys end in a 404. Language switcher URLs are fixed to point to the detail page.

## Translations

Translatable fields are stored as `translations.<lang>.<field>`. `getTranslated()` returns the value for the current language and falls back to the untranslated field if it is empty. Currently the blueprints have German fields for the photo description and the album title and intro.

## EXIF on save

* New master image uploaded: the EXIF fields are overwritten with the new image's values.
* Any other save: only empty fields are filled, so your manual corrections are kept.
* Formats: EXIF is read only from JPEG and TIFF. PNG and WebP masters are skipped.
* Without a title, the capture date is used (see `auto_title_date_format`). An automatic title follows a new master image; a title entered by hand is kept.

## Photo picker

The album editor uses a custom Admin2 field (`admin-next/fields/photo-picker.js`) to select and order photos. It loads them from the API endpoint `GET /photography/photos`, which requires the `admin.albums.list` permission.

## Allowing RAW uploads

Grav only accepts uploads whose file extension is a known media type, and it also checks that the MIME type sent by the browser matches the extension. RAW formats are unknown to Grav by default, so add them to your site configuration.

`user/config/media.yaml` (registers the extensions):

```yaml
types:
  dng: { type: file, thumb: media/thumb.png, mime: image/x-adobe-dng }
  cr2: { type: file, thumb: media/thumb.png, mime: image/x-canon-cr2 }
  cr3: { type: file, thumb: media/thumb.png, mime: image/x-canon-cr3 }
  nef: { type: file, thumb: media/thumb.png, mime: image/x-nikon-nef }
  arw: { type: file, thumb: media/thumb.png, mime: image/x-sony-arw }
  raf: { type: file, thumb: media/thumb.png, mime: image/x-fuji-raf }
  orf: { type: file, thumb: media/thumb.png, mime: image/x-olympus-orf }
  rw2: { type: file, thumb: media/thumb.png, mime: image/x-panasonic-rw2 }
```

`user/config/mime.yaml` (browsers report RAW files inconsistently, either as a vendor type or as `application/octet-stream`, so accept both):

```yaml
types:
  dng: [image/x-adobe-dng, image/dng, application/octet-stream]
  cr2: [image/x-canon-cr2, application/octet-stream]
  cr3: [image/x-canon-cr3, application/octet-stream]
  nef: [image/x-nikon-nef, application/octet-stream]
  arw: [image/x-sony-arw, application/octet-stream]
  raf: [image/x-fuji-raf, application/octet-stream]
  orf: [image/x-olympus-orf, application/octet-stream]
  rw2: [image/x-panasonic-rw2, application/octet-stream]
```

Both files are merged with Grav's defaults in `system/config/`, so only the additions are needed. To support another RAW format, add its extension to both files and to the `accept` list of the `raw` field in `blueprints/flex-objects/photos.yaml`. Large RAW files may also require raising `upload_max_filesize` and `post_max_size` in PHP.

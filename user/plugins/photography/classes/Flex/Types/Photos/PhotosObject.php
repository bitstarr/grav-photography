<?php

declare(strict_types=1);

namespace Grav\Plugin\Photography\Flex\Types\Photos;

use Grav\Common\Flex\Types\Generic\GenericObject;
use Grav\Common\Grav;
use Grav\Plugin\Photography\Flex\Traits\TranslatableTrait;

/**
 * Class PhotosObject
 *
 * On save:
 *  - reads EXIF data from the master image and fills the EXIF fields
 *    (when the master is replaced they are overwritten, otherwise only empty fields are filled,
 *    so manual corrections survive)
 *  - sets the title to the capture date if no title was entered
 *    (an automatic title follows a replaced master; a title entered by hand is kept)
 *
 * Admin-next uploads the file into the object folder first and then saves the object,
 * so the master image is always read from the stored file.
 *
 * @extends GenericObject
 */
class PhotosObject extends GenericObject
{
    // getTranslated(): translatable field `description`
    use TranslatableTrait;

    /** Form field holding the master image. */
    protected const IMAGE_FIELD = 'image';

    /** Fields derived from EXIF data. */
    protected const EXIF_FIELDS = ['capture_date', 'camera', 'lens', 'shutter', 'aperture', 'iso', 'focal_length'];

    /** Internal property: "filename|size" of the master image the EXIF fields were read from. */
    protected const EXIF_SOURCE_FIELD = 'exif_source';

    /**
     * {@inheritdoc}
     */
    public function save()
    {
        $this->applyExif();
        $this->applyDefaultTitle();
        $this->applyPublishDate();

        return parent::save();
    }

    /**
     * Set the publish date to now if it is empty; normalize it to `Y-m-d H:i` otherwise,
     * so string sorting (see PhotosCollection::sort()) stays chronological.
     */
    protected function applyPublishDate(): void
    {
        $value = $this->getProperty('publish_date');
        $timestamp = static::isEmptyValue($value) ? time() : strtotime((string)$value);
        if ($timestamp === false) {
            return;
        }

        $this->setProperty('publish_date', date('Y-m-d H:i', $timestamp));
    }

    /**
     * Fill EXIF-derived fields from the master image.
     */
    protected function applyExif(): void
    {
        $file = $this->findMasterImageFile();
        if (null === $file) {
            return;
        }

        $source = static::sourceSignature($file);
        $previous = $this->getProperty(static::EXIF_SOURCE_FIELD);

        // Photos saved before the signature existed have no previous source: treat the
        // current master as the known one instead of overwriting manual corrections.
        $isReplaced = $previous !== null && $previous !== $source;

        if (!$isReplaced && $previous === $source && !$this->hasEmptyExifFields()) {
            return;
        }

        if ($isReplaced && $this->hasAutomaticTitle()) {
            // Let applyDefaultTitle() regenerate it from the new capture date.
            $this->setProperty('title', null);
        }

        foreach (static::readExif($file) as $field => $value) {
            if ($value !== null && ($isReplaced || static::isEmptyValue($this->getProperty($field)))) {
                $this->setProperty($field, $value);
            }
        }

        $this->setProperty(static::EXIF_SOURCE_FIELD, $source);
    }

    /**
     * Use the capture date as title when no title has been entered.
     */
    protected function applyDefaultTitle(): void
    {
        if (!static::isEmptyValue($this->getProperty('title'))) {
            return;
        }

        $title = $this->buildAutomaticTitle();
        if ($title !== null) {
            $this->setProperty('title', $title);
        }
    }

    /**
     * True if the current title is the one generated from the current capture date.
     */
    protected function hasAutomaticTitle(): bool
    {
        $title = $this->getProperty('title');

        return static::isEmptyValue($title) || $title === $this->buildAutomaticTitle();
    }

    protected function buildAutomaticTitle(): ?string
    {
        $date = $this->getProperty('capture_date');
        $timestamp = $date ? strtotime((string)$date) : false;
        if ($timestamp === false) {
            return null;
        }

        $format = (string)Grav::instance()['config']->get('plugins.photography.auto_title_date_format', 'Y-m-d H:i');

        return date($format ?: 'Y-m-d H:i', $timestamp);
    }

    /**
     * Absolute path of the stored master image, or null if there is none.
     */
    protected function findMasterImageFile(): ?string
    {
        $images = $this->getProperty(static::IMAGE_FIELD);
        $folder = $this->getMediaFolder();
        if (!is_array($images) || !$images || !$folder) {
            return null;
        }

        $image = reset($images);
        $name = is_array($image) ? ($image['name'] ?? null) : null;
        if (!$name) {
            return null;
        }

        $path = $folder . '/' . basename($name);
        if (str_contains($path, '://')) {
            $path = Grav::instance()['locator']->findResource($path, true);
        }

        return $path && is_file($path) ? $path : null;
    }

    /**
     * Identifies a master image by file name and size, so a different file
     * uploaded under the same name is detected as well.
     */
    protected static function sourceSignature(string $path): string
    {
        return basename($path) . '|' . (int)filesize($path);
    }

    protected function hasEmptyExifFields(): bool
    {
        foreach (static::EXIF_FIELDS as $field) {
            if (static::isEmptyValue($this->getProperty($field))) {
                return true;
            }
        }

        return false;
    }

    /**
     * Read and normalize EXIF data. Missing values are returned as null.
     *
     * @param string $file
     * @return array<string,mixed>
     */
    public static function readExif(string $file): array
    {
        if (!function_exists('exif_read_data')) {
            return [];
        }

        // Only JPEG and TIFF carry EXIF readable by PHP.
        $type = @exif_imagetype($file);
        if (!in_array($type, [IMAGETYPE_JPEG, IMAGETYPE_TIFF_II, IMAGETYPE_TIFF_MM], true)) {
            return [];
        }

        $data = @exif_read_data($file, 'EXIF', false);
        if (!is_array($data)) {
            return [];
        }

        return [
            'capture_date' => static::parseDate($data['DateTimeOriginal'] ?? $data['DateTimeDigitized'] ?? $data['DateTime'] ?? null),
            'camera' => static::parseCamera($data['Make'] ?? null, $data['Model'] ?? null),
            'lens' => static::cleanString($data['LensModel'] ?? $data['UndefinedTag:0xA434'] ?? null),
            'shutter' => static::parseShutter($data['ExposureTime'] ?? null),
            'aperture' => static::roundOrNull(static::parseRational($data['FNumber'] ?? null), 1),
            'iso' => static::parseIso($data['ISOSpeedRatings'] ?? $data['PhotographicSensitivity'] ?? $data['UndefinedTag:0x8833'] ?? null),
            'focal_length' => static::roundOrNull(static::parseRational($data['FocalLength'] ?? null), 1),
        ];
    }

    protected static function parseDate(mixed $value): ?string
    {
        $value = static::cleanString($value);
        if (!$value) {
            return null;
        }

        $date = \DateTime::createFromFormat('Y:m:d H:i:s', $value);

        return $date ? $date->format('Y-m-d H:i') : null;
    }

    protected static function parseCamera(mixed $make, mixed $model): ?string
    {
        $make = static::cleanString($make);
        $model = static::cleanString($model);

        if (!$model) {
            return $make;
        }
        // Many models already contain the brand ("Canon EOS R5"); avoid "Canon Canon EOS R5".
        if (!$make || stripos($model, strtok($make, ' ')) === 0) {
            return $model;
        }

        return ucwords(strtolower($make)) . ' ' . $model;
    }

    protected static function parseShutter(mixed $value): ?string
    {
        $seconds = static::parseRational($value);
        if (!$seconds) {
            return null;
        }
        if ($seconds >= 1) {
            return rtrim(rtrim(number_format($seconds, 1, '.', ''), '0'), '.');
        }

        return '1/' . (int)round(1 / $seconds);
    }

    protected static function parseIso(mixed $value): ?int
    {
        if (is_array($value)) {
            $value = reset($value);
        }

        return is_numeric($value) && (int)$value > 0 ? (int)$value : null;
    }

    /**
     * Parse EXIF rationals ("28/10") and plain numbers.
     */
    protected static function parseRational(mixed $value): ?float
    {
        if (is_array($value)) {
            $value = reset($value);
        }
        if (is_int($value) || is_float($value)) {
            return (float)$value;
        }
        if (!is_string($value)) {
            return null;
        }
        if (str_contains($value, '/')) {
            [$num, $den] = array_map('floatval', explode('/', $value, 2));

            return $den > 0 ? $num / $den : null;
        }

        return is_numeric($value) ? (float)$value : null;
    }

    protected static function roundOrNull(?float $value, int $precision): ?float
    {
        return $value === null || $value <= 0 ? null : round($value, $precision);
    }

    protected static function cleanString(mixed $value): ?string
    {
        if (!is_string($value)) {
            return null;
        }
        $value = trim(str_replace("\0", '', $value));

        return $value !== '' ? $value : null;
    }

    protected static function isEmptyValue(mixed $value): bool
    {
        return $value === null || $value === '' || $value === [];
    }
}

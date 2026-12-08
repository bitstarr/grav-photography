<?php

declare(strict_types=1);

namespace Grav\Plugin\Photography\Flex\Types\Albums;

use Grav\Common\Flex\Types\Generic\GenericObject;
use Grav\Common\Grav;
use Grav\Framework\Flex\Interfaces\FlexCollectionInterface;
use Grav\Framework\Flex\Interfaces\FlexObjectInterface;
use Grav\Plugin\Photography\Flex\Traits\TranslatableTrait;

/**
 * Class AlbumsObject
 *
 * An album is a curated, ordered selection of photos. It stores only photo keys
 * (`photos`, in display order) and an optional `cover` photo key.
 *
 * On save the slug is derived from the title if empty, and made unique.
 *
 * @extends GenericObject
 */
class AlbumsObject extends GenericObject
{
    // getTranslated(): translatable fields `title`, `intro`
    use TranslatableTrait;

    /** Flex directory the photo keys refer to. */
    public const PHOTOS_DIRECTORY = 'photos';

    /**
     * {@inheritdoc}
     */
    public function save()
    {
        $this->applySlug();

        return parent::save();
    }

    /**
     * Published photos of this album in curated order.
     * Keys of deleted or unpublished photos are skipped.
     */
    public function getPhotos(): ?FlexCollectionInterface
    {
        $collection = static::getPhotosCollection();
        if (!$collection) {
            return null;
        }

        $keys = array_values(array_filter(array_map('strval', (array)$this->getProperty('photos', []))));

        // select() is documented as returning CollectionInterface (@phpstan-return static), so IDEs miss filterBy()
        /** @var FlexCollectionInterface $selected */
        $selected = $collection->select($keys);

        return $selected->filterBy(['published' => true]);
    }

    /**
     * Cover photo: the chosen cover if it is published, otherwise the first photo of the album.
     */
    public function getCover(): ?FlexObjectInterface
    {
        $photos = $this->getPhotos();
        $cover = (string)$this->getProperty('cover', '');

        if ($cover !== '') {
            $photo = static::getPhotosCollection()?->get($cover);
            if ($photo && $photo->getProperty('published')) {
                return $photo;
            }
        }

        return $photos?->first() ?: null;
    }

    protected static function getPhotosCollection(): ?FlexCollectionInterface
    {
        return Grav::instance()['flex']->getDirectory(static::PHOTOS_DIRECTORY)?->getCollection();
    }

    /**
     * Derive the slug from the title if empty and make it unique among albums.
     */
    protected function applySlug(): void
    {
        $slug = static::slugify((string)($this->getProperty('slug') ?: $this->getProperty('title')));
        if ($slug === '') {
            return;
        }

        $taken = [];
        foreach ($this->getFlexDirectory()->getCollection() as $key => $album) {
            if ($key !== $this->getKey()) {
                $taken[(string)$album->getProperty('slug')] = true;
            }
        }

        $unique = $slug;
        for ($i = 2; isset($taken[$unique]); $i++) {
            $unique = $slug . '-' . $i;
        }

        $this->setProperty('slug', $unique);
    }

    public static function slugify(string $text): string
    {
        $text = strtr(mb_strtolower(trim($text)), ['ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'ß' => 'ss']);
        if (class_exists(\Transliterator::class)) {
            $text = \Transliterator::create('Any-Latin; Latin-ASCII')?->transliterate($text) ?: $text;
        }

        return trim((string)preg_replace('/[^a-z0-9]+/', '-', strtolower($text)), '-');
    }
}

<?php

declare(strict_types=1);

namespace Grav\Plugin\Photography\Flex\Types\Albums;

use Grav\Common\Flex\Types\Generic\GenericCollection;

/**
 * Class AlbumsCollection
 *
 * @extends GenericCollection<string,AlbumsObject>
 */
class AlbumsCollection extends GenericCollection
{
    /**
     * Find an album by its slug.
     */
    public function findBySlug(string $slug): ?AlbumsObject
    {
        foreach ($this as $album) {
            if ($album instanceof AlbumsObject && $album->getProperty('slug') === $slug) {
                return $album;
            }
        }

        return null;
    }
}

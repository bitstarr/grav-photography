<?php

declare(strict_types=1);

/**
 * @package    Grav\Common\Flex
 *
 * @copyright  Copyright (c) 2015 - 2021 Trilby Media, LLC. All rights reserved.
 * @license    MIT License; see LICENSE file for details.
 */

namespace Grav\Plugin\Photography\Flex\Types\Photos;

use Grav\Common\Flex\Types\Generic\GenericCollection;

/**
 * Class PhotosCollection
 * @package Grav\Common\Flex\Generic
 *
 * @extends FlexCollection<string,GenericObject>
 */
class PhotosCollection extends GenericCollection
{
    /**
     * Sorting by `publish_date` always uses `capture_date` (same direction) as secondary key.
     * The admin list API only passes a single sort field, so the tiebreaker is added here.
     *
     * {@inheritdoc}
     */
    public function sort(array $order)
    {
        if (array_key_first($order) === 'publish_date' && !array_key_exists('capture_date', $order)) {
            $order['capture_date'] = $order['publish_date'];
        }

        return parent::sort($order);
    }
}

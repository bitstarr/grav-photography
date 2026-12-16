<?php

declare(strict_types=1);

namespace Grav\Plugin\Photography\Api;

use Grav\Plugin\Api\Controllers\AbstractApiController;
use Grav\Plugin\Api\Response\ApiResponse;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * API endpoints for the admin2 photo picker (admin-next/fields/photo-picker.js).
 *
 * Only loaded when the API plugin fires onApiRegisterRoutes, so referencing
 * AbstractApiController here is safe.
 */
class PhotosApiController extends AbstractApiController
{
    /** Thumbnail edge length in px (square crop). */
    protected const THUMB_SIZE = 320;

    /**
     * GET /photography/photos — all photos with thumbnail, newest first.
     */
    public function index(ServerRequestInterface $request): ResponseInterface
    {
        $this->requirePermission($request, 'admin.albums.list');

        $directory = $this->grav['flex']->getDirectory('photos');
        if (!$directory) {
            return ApiResponse::create([]);
        }

        // Thumbnails of large masters are generated on first request and cached by Grav afterwards.
        @set_time_limit(0);

        $data = [];
        foreach ($directory->getCollection()->sort(['publish_date' => 'DESC', 'capture_date' => 'DESC']) as $key => $photo) {
            $data[] = [
                'key' => (string)$key,
                'title' => (string)($photo->getProperty('title') ?: $key),
                'place' => (string)$photo->getProperty('place', ''),
                'country' => (string)$photo->getProperty('country', ''),
                'capture_date' => (string)$photo->getProperty('capture_date', ''),
                'tags' => array_values((array)$photo->getProperty('tags', [])),
                'published' => (bool)$photo->getProperty('published'),
                'thumb' => $this->thumbUrl($photo),
            ];
        }

        return ApiResponse::create($data);
    }

    protected function thumbUrl($photo): ?string
    {
        $images = $photo->getProperty('image');
        $filename = is_array($images) ? array_key_first($images) : null;
        if (!$filename) {
            return null;
        }

        $medium = $photo->getMedia()->get($filename);
        if (!$medium || !method_exists($medium, 'cropZoom')) {
            return null;
        }

        try {
            return $medium->cropZoom(static::THUMB_SIZE, static::THUMB_SIZE)->quality(80)->url();
        } catch (\Throwable) {
            return null;
        }
    }
}

<?php

namespace Tests\Unit;

use App\Support\PhotoStore;
use Tests\TestCase;

class PhotoStoreTest extends TestCase
{
    public function test_old_style_names_become_cloudinary_urls(): void
    {
        $store = new PhotoStore('cloudinary://key:secret@djv9g04ze');

        $this->assertSame(
            'https://res.cloudinary.com/djv9g04ze/image/upload/v1672240269/abcdefghij0123456789.jpg',
            $store->url('v1672240269-abcdefghij0123456789.jpg'),
        );
        $this->assertSame('abcdefghij0123456789', $store->publicId('v1672240269-abcdefghij0123456789.jpg'));
    }

    public function test_old_style_names_without_cloudinary_use_local_uploads(): void
    {
        $this->assertSame(asset('uploads/v1672240269-abc.jpg'), (new PhotoStore(null))->url('v1672240269-abc.jpg'));
    }

    public function test_cloudinary_urls(): void
    {
        $store = new PhotoStore('cloudinary://key:secret@demo');
        $url = 'https://res.cloudinary.com/demo/image/upload/v1700000000/smnhs/employees/xyz789.png';

        $this->assertSame($url, $store->url($url));
        $this->assertSame('smnhs/employees/xyz789', $store->publicId($url));
    }

    public function test_local_and_missing_photos(): void
    {
        $store = new PhotoStore(null);

        $this->assertSame(asset('uploads/local-abc.jpg'), $store->url('uploads/local-abc.jpg'));
        $this->assertNull($store->url(null));
        $this->assertNull($store->url(''));
    }
}

<?php

declare(strict_types=1);

namespace MyCms\Tests\Integration\Media;

use MyCms\Tests\Support\ContentTestCase;
use MyCms\Tests\Support\TestImages;
use PHPUnit\Framework\Attributes\Test;

/**
 * Album (A10, P8, P9) e criterio di completamento di F3: 50 foto caricate in un album.
 */
final class AlbumTest extends ContentTestCase
{
    /**
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private function createAlbum(string $title, array $extra = []): array
    {
        return $this->request('POST', '/api/admin/albums', ['title' => $title] + $extra)->assertStatus(201)->json();
    }

    #[Test]
    public function cinquantaFotoCaricateInUnAlbum(): void
    {
        $this->loginAsAdmin();
        $album = $this->createAlbum('Vacanze in Sardegna', ['event_date' => '2026-08-15', 'description_html' => '<p>Mare <script>x</script></p>']);
        self::assertSame('vacanze-in-sardegna', $album['slug']);
        self::assertSame('<p>Mare </p>', $album['description_html']);
        self::assertNull($album['cover']);

        $ids = [];
        for ($i = 1; $i <= 50; ++$i) {
            $file = TestImages::create($i % 2 === 0 ? 'jpeg' : 'png', 1200 + $i, 900, "foto-{$i}." . ($i % 2 === 0 ? 'jpg' : 'png'));
            $media = $this->upload('/api/admin/media', $file, null, ['album_id' => (string) $album['id'], 'alt' => "Foto {$i}"])->assertStatus(201);
            $ids[] = $media->get('id');
            self::assertSame([['entity_type' => 'album', 'entity_id' => $album['id'], 'title' => 'Vacanze in Sardegna']], array_values(array_filter(
                (array) $media->get('usages'),
                static fn(array $u): bool => $u['entity_type'] === 'album',
            )));
        }

        $detail = $this->request('GET', '/api/admin/albums/' . $album['id'])->assertStatus(200);
        self::assertSame(50, $detail->get('photo_count'));
        self::assertSame($ids, array_column((array) $detail->get('photos'), 'media_id'));
        self::assertSame($ids[0], $detail->get('cover_media_id'));

        // Varianti corrette per ogni foto: thumb e medium, nel formato originale e in WebP.
        foreach ((array) $detail->get('photos') as $photo) {
            \assert(\is_array($photo));
            $variants = $photo['image']['variants'];
            self::assertSame(['original', 'thumb', 'medium'], array_keys($variants));
            self::assertSame(400, $variants['thumb']['width']);
            self::assertSame(1024, $variants['medium']['width']);
            foreach (['thumb', 'medium'] as $name) {
                self::assertCount(2, $variants[$name]['urls']);
                foreach ($variants[$name]['urls'] as $url) {
                    self::assertFileExists($this->mediaPath() . substr((string) $url, \strlen('/media')));
                }
            }
        }
        self::assertCount(50, glob($this->mediaPath() . '/*/*/*', GLOB_ONLYDIR) ?: []);
    }

    #[Test]
    public function ordineDidascalieECopertina(): void
    {
        $this->loginAsAdmin();
        $album = $this->createAlbum('Gita');
        $ids = [];
        foreach (['a', 'b', 'c'] as $name) {
            $ids[$name] = self::int($this->upload('/api/admin/media', TestImages::create('jpeg', 500, 400, "{$name}.jpg"), null, ['album_id' => (string) $album['id']])->get('id'));
        }
        $other = self::int($this->upload('/api/admin/media', TestImages::create('jpeg', 500, 400, 'd.jpg'))->get('id'));

        $saved = $this->request('PUT', '/api/admin/albums/' . $album['id'] . '/photos', [
            'photos' => [
                ['media_id' => $ids['c'], 'caption' => 'Ultima diventa prima'],
                ['media_id' => $other, 'caption' => 'Aggiunta dalla libreria'],
                ['media_id' => $ids['a']],
            ],
            'cover_media_id' => $other,
        ])->assertStatus(200);

        self::assertSame([$ids['c'], $other, $ids['a']], array_column((array) $saved->get('photos'), 'media_id'));
        self::assertSame(['Ultima diventa prima', 'Aggiunta dalla libreria', ''], array_column((array) $saved->get('photos'), 'caption'));
        self::assertSame($other, $saved->get('cover.id'));
        // "b" è uscita dall'album ma resta nella media library, eliminabile perché non più usata.
        $this->request('DELETE', '/api/admin/media/' . $ids['b'])->assertStatus(204);
        $this->request('DELETE', '/api/admin/media/' . $ids['a'])->assertProblem(409, 'in-use');

        $invalid = fn(array $body): array => array_keys((array) $this->request('PUT', '/api/admin/albums/' . $album['id'] . '/photos', $body)->assertProblem(422, 'validation')->get('errors'));
        self::assertSame(['photos'], $invalid(['photos' => [['media_id' => $ids['a']], ['media_id' => $ids['a']]]]));
        self::assertSame(['photos'], $invalid(['photos' => [['media_id' => 99999]]]));
        self::assertSame(['photos'], $invalid(['photos' => [['media_id' => $ids['a'], 'caption' => "a\nb"]]]));
        self::assertSame(['cover_media_id'], $invalid(['photos' => [['media_id' => $ids['a']]], 'cover_media_id' => $ids['c']]));

        // Senza foto la copertina sparisce.
        self::assertNull($this->request('PUT', '/api/admin/albums/' . $album['id'] . '/photos', ['photos' => []])->assertStatus(200)->get('cover'));
    }

    #[Test]
    public function crudEValidazione(): void
    {
        $this->loginAsAdmin();
        $first = $this->createAlbum('Monti', ['event_date' => '2026-01-10']);
        $second = $this->createAlbum('Monti');
        self::assertSame('monti-2', $second['slug']);
        self::assertSame(1, $second['ordering']);

        $errors = fn(array $body): array => array_keys((array) $this->request('POST', '/api/admin/albums', $body)->assertProblem(422, 'validation')->get('errors'));
        self::assertSame(['slug'], $errors(['title' => 'X', 'slug' => 'monti']));
        self::assertSame(['event_date'], $errors(['title' => 'X', 'event_date' => '2026-02-30']));
        self::assertSame(['title'], $errors(['title' => '']));

        $updated = $this->request('PUT', '/api/admin/albums/' . $first['id'], ['title' => 'Monti 2026', 'slug' => 'monti-2026', 'access' => 'registered'])->assertStatus(200);
        self::assertSame('monti-2026', $updated->get('slug'));
        self::assertNull($updated->get('event_date'));
        self::assertCount(2, (array) $this->request('GET', '/api/admin/albums')->get('data'));

        $this->createMenuItem('Monti', 'album', self::int($first['id']));
        $this->request('DELETE', '/api/admin/albums/' . $first['id'])->assertProblem(409, 'in-use');
        $this->request('DELETE', '/api/admin/albums/' . $second['id'])->assertStatus(204);
    }

    #[Test]
    public function albumSulSitoPubblico(): void
    {
        $this->loginAsAdmin();
        $public = $this->createAlbum('Mare', ['event_date' => '2026-08-01']);
        $this->createAlbum('Riservato', ['access' => 'registered']);
        $this->createAlbum('Bozza', ['is_published' => false]);
        $this->upload('/api/admin/media', TestImages::create('jpeg', 1600, 1000, 'mare.jpg'), null, ['album_id' => (string) $public['id'], 'alt' => 'Il mare'])->assertStatus(201);
        $this->asGuest();

        $index = $this->request('GET', '/api/albums')->assertStatus(200);
        self::assertSame(['Mare'], array_column((array) $index->get('data'), 'title'));
        self::assertSame('Il mare', $index->get('data.0.cover.alt'));
        self::assertSame(1, $index->get('data.0.photo_count'));

        $album = $this->request('GET', '/api/albums/mare')->assertStatus(200);
        self::assertSame('Il mare', $album->get('photos.0.image.alt'));
        self::assertStringStartsWith('/media/', (string) $album->get('photos.0.image.variants.medium.urls.webp'));
        $this->request('GET', '/api/albums/riservato')->assertProblem(401, 'login-required');
        $this->request('GET', '/api/albums/bozza')->assertProblem(404, 'not-found');

        // Le stesse forme da /api/resolve.
        self::assertSame(['Mare'], array_column((array) $this->resolve('/album')->get('data.albums'), 'title'));
        $resolved = $this->resolve('/album/mare')->assertStatus(200);
        self::assertSame('album', $resolved->get('type'));
        self::assertCount(1, (array) $resolved->get('data.album.photos'));
        $this->resolve('/album/riservato')->assertProblem(401, 'login-required');

        $this->createUser('mario');
        $this->login('mario')->assertStatus(200);
        self::assertSame(['Mare', 'Riservato'], array_column((array) $this->request('GET', '/api/albums')->get('data'), 'title'));
    }
}

<?php

namespace Tests\Feature\Api\Books;

use App\Models\Book;
use App\Models\BookPhoto;
use App\Models\User;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * POST /books/{book}/photos and DELETE /books/{book}/photos/{photo} (#39, RF-09): up to 5 photos per book.
 * Only the owner can add or delete them. Files go to the photos disk (config filesystems.photos_disk),
 * the database only keeps the path.
 */
class BookPhotosTest extends TestCase
{
    use RefreshDatabase;

    /** Fake version of the photos disk: nothing is written to the real disk or bucket. */
    private FilesystemAdapter $photosDisk;

    private User $owner;

    private Book $book;

    protected function setUp(): void
    {
        parent::setUp();

        $this->photosDisk = Storage::fake(config('filesystems.photos_disk'));
        $this->owner = User::factory()->create();
        $this->book = Book::factory()->for($this->owner)->create();
    }

    /** @param  list<UploadedFile>  $photos */
    private function upload(User $user, Book $book, array $photos): TestResponse
    {
        return $this->withToken($user->createToken('test')->plainTextToken)
            ->postJson("/api/books/{$book->id}/photos", ['photos' => $photos]);
    }

    /** $count fake images, as the browser would send them. */
    private function images(int $count): array
    {
        return array_map(fn (int $i) => UploadedFile::fake()->image("foto-$i.jpg"), range(1, $count));
    }

    /** A photo already on the book, with its file really on the (fake) disk. */
    private function existingPhoto(Book $book): BookPhoto
    {
        $photo = BookPhoto::factory()->for($book)->create();
        $this->photosDisk->put($photo->path, 'contenido');

        return $photo;
    }

    private function deletePhoto(User $user, Book $book, BookPhoto $photo): TestResponse
    {
        return $this->withToken($user->createToken('test')->plainTextToken)
            ->deleteJson("/api/books/{$book->id}/photos/{$photo->id}");
    }

    // ------------------------------------------------------------------
    // Upload
    // ------------------------------------------------------------------

    /** Without a token, 401 and nothing is stored. */
    public function test_upload_requires_a_token(): void
    {
        $this->postJson("/api/books/{$this->book->id}/photos", ['photos' => $this->images(1)])
            ->assertUnauthorized();

        $this->assertDatabaseCount('book_photos', 0);
    }

    /** The owner uploads photos: they are stored, saved as rows, and the book comes back with their URLs. */
    public function test_owner_uploads_photos(): void
    {
        $response = $this->upload($this->owner, $this->book, $this->images(2));

        $response->assertOk()
            ->assertJsonPath('data.id', $this->book->id)
            ->assertJsonCount(2, 'data.photos');

        $paths = BookPhoto::where('book_id', $this->book->id)->pluck('path');
        $this->assertCount(2, $paths);
        foreach ($paths as $path) {
            $this->photosDisk->assertExists($path);
        }

        // Each photo in the response has its id and the URL of its file
        $this->assertEqualsCanonicalizing(
            $paths->map(fn (string $path) => $this->photosDisk->url($path))->all(),
            $response->json('data.photos.*.url'),
        );
    }

    /** Up to 5 in total: with 3 already there, 2 more is fine. */
    public function test_up_to_five_photos_in_total(): void
    {
        foreach (range(1, 3) as $i) {
            $this->existingPhoto($this->book);
        }

        $this->upload($this->owner, $this->book, $this->images(2))
            ->assertOk()
            ->assertJsonCount(5, 'data.photos');
    }

    /** The sixth photo is 422, counting the ones the book already has, and nothing new is stored. */
    public function test_sixth_photo_is_rejected(): void
    {
        foreach (range(1, 5) as $i) {
            $this->existingPhoto($this->book);
        }

        $this->upload($this->owner, $this->book, $this->images(1))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['photos']);

        $this->assertDatabaseCount('book_photos', 5);
        $this->assertCount(5, $this->photosDisk->allFiles());
    }

    /** More than 5 in one request is also 422. */
    public function test_more_than_five_in_one_request_is_rejected(): void
    {
        $this->upload($this->owner, $this->book, $this->images(6))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['photos']);

        $this->assertDatabaseCount('book_photos', 0);
        $this->assertEmpty($this->photosDisk->allFiles());
    }

    /** A file that is not an image is 422. */
    public function test_only_images_are_accepted(): void
    {
        $pdf = UploadedFile::fake()->create('libro.pdf', 100, 'application/pdf');

        $this->upload($this->owner, $this->book, [$pdf])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['photos.0']);

        $this->assertDatabaseCount('book_photos', 0);
    }

    /** Someone else's book: 403 and nothing is stored. */
    public function test_only_the_owner_can_upload(): void
    {
        $stranger = User::factory()->create();

        $this->upload($stranger, $this->book, $this->images(1))->assertForbidden();

        $this->assertDatabaseCount('book_photos', 0);
        $this->assertEmpty($this->photosDisk->allFiles());
    }

    /** A book that doesn't exist: 404. */
    public function test_upload_to_a_missing_book_is_404(): void
    {
        $this->withToken($this->owner->createToken('test')->plainTextToken)
            ->postJson('/api/books/999999/photos', ['photos' => $this->images(1)])
            ->assertNotFound();
    }

    // ------------------------------------------------------------------
    // Delete
    // ------------------------------------------------------------------

    /** Without a token, 401 and the photo stays. */
    public function test_delete_requires_a_token(): void
    {
        $photo = $this->existingPhoto($this->book);

        $this->deleteJson("/api/books/{$this->book->id}/photos/{$photo->id}")->assertUnauthorized();

        $this->assertDatabaseHas('book_photos', ['id' => $photo->id]);
    }

    /** The owner deletes a photo: 204, and both the row and the file are gone. */
    public function test_owner_deletes_a_photo(): void
    {
        $photo = $this->existingPhoto($this->book);
        $other = $this->existingPhoto($this->book);

        $this->deletePhoto($this->owner, $this->book, $photo)->assertNoContent();

        $this->assertDatabaseMissing('book_photos', ['id' => $photo->id]);
        $this->photosDisk->assertMissing($photo->path);
        // Only that one: the book's other photo is untouched
        $this->assertDatabaseHas('book_photos', ['id' => $other->id]);
        $this->photosDisk->assertExists($other->path);
    }

    /** Someone else's book: 403, and the row and the file stay. */
    public function test_only_the_owner_can_delete(): void
    {
        $photo = $this->existingPhoto($this->book);
        $stranger = User::factory()->create();

        $this->deletePhoto($stranger, $this->book, $photo)->assertForbidden();

        $this->assertDatabaseHas('book_photos', ['id' => $photo->id]);
        $this->photosDisk->assertExists($photo->path);
    }

    /**
     * A photo of ANOTHER book, through a book of mine: 404. Otherwise I could delete anyone's photos
     * by putting my own book id in the URL.
     */
    public function test_photo_of_another_book_is_404(): void
    {
        $someoneElsesPhoto = $this->existingPhoto(Book::factory()->create());

        $this->deletePhoto($this->owner, $this->book, $someoneElsesPhoto)->assertNotFound();

        $this->assertDatabaseHas('book_photos', ['id' => $someoneElsesPhoto->id]);
        $this->photosDisk->assertExists($someoneElsesPhoto->path);
    }
}

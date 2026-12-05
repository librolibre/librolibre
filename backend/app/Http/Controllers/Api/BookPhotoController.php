<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Resources\CatalogBookResource;
use App\Models\Book;
use Dedoc\Scramble\Attributes\Group;
use Dedoc\Scramble\Attributes\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * The photos of a book (#39, RF-09): up to 5, and only the owner can add or delete them.
 * The files go to the photos disk (config filesystems.photos_disk: public locally, a bucket in production);
 * book_photos only keeps the path.
 * Route parameters stay scalars (as in the stub) and the book is looked up by hand: 404 if it doesn't exist.
 */
#[Group('My books')]
class BookPhotoController extends Controller
{
    /** RF-09: a book has at most 5 photos in total */
    private const MAX_PHOTOS = 5;

    /**
     * Añadir fotos a la ficha de un libro
     *
     * Se pueden subir hasta 5 fotos de un libro (en total, contando las que ya tiene). JPG o PNG, hasta 2 MB cada una.
     */
    #[Response(status: 403, description: 'El usuario no tiene permiso para esta acción.', type: 'array{message: string}')]
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    public function store(Request $request, int $book)
    {
        $book = $this->ownBook($request, $book);

        // The same types and size as the profile photo
        $validated = $request->validate([
            'photos' => ['required', 'array', 'max:'.self::MAX_PHOTOS],
            'photos.*' => ['file', 'image', 'mimes:jpg,jpeg,png', 'max:2048'],
        ]);

        // max:5 only counts this request: the photos the book already has count too
        $existing = $book->photos()->count();
        if ($existing + count($validated['photos']) > self::MAX_PHOTOS) {
            throw ValidationException::withMessages([
                'photos' => 'Un libro puede tener como máximo '.self::MAX_PHOTOS." fotos (ya tiene $existing).",
            ]);
        }

        $disk = config('filesystems.photos_disk');
        // New photos go after the existing ones
        $position = ($book->photos()->max('position') ?? -1) + 1;
        $storedPaths = [];

        try {
            DB::transaction(function () use ($validated, $book, $disk, &$position, &$storedPaths) {
                foreach ($validated['photos'] as $file) {
                    // store() gives the file a random name and returns its path; only the path is saved
                    $path = $file->store('book-photos', $disk);
                    $storedPaths[] = $path;
                    $book->photos()->create(['path' => $path, 'position' => $position++]);
                }
            });
        } catch (Throwable $e) {
            // The rows were rolled back: remove the files too, so none is left without its row
            Storage::disk($disk)->delete($storedPaths);

            throw $e;
        }

        return new CatalogBookResource(
            $book->fresh(['categories', 'defects', 'language', 'bindingType', 'condition', 'photos', 'user.languages']),
        );
    }

    /**
     * Eliminar una foto de la ficha del un libro
     */
    #[Response(status: 403, description: 'El usuario no tiene permiso para esta acción.', type: 'array{message: string}')]
    #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    public function destroy(Request $request, int $book, int $photo)
    {
        $book = $this->ownBook($request, $book);

        // Through the book: a photo of another book is a 404, even with my own book id in the URL
        $photo = $book->photos()->find($photo);
        abort_if($photo === null, 404, 'El recurso no existe o no es visible para el usuario.');

        // The row first: if deleting the file failed, we'd have a leftover file, never a row pointing to nothing
        $photo->delete();
        Storage::disk(config('filesystems.photos_disk'))->delete($photo->path);

        return response()->noContent();
    }

    /**
     * The book, if it exists (404) and belongs to the logged-in user (403).
     */
    private function ownBook(Request $request, int $id): Book
    {
        $book = Book::find($id);
        abort_if($book === null, 404, 'El recurso no existe o no es visible para el usuario.');
        abort_if($book->user_id !== $request->user()->id, 403, 'El usuario no tiene permiso para esta acción.');

        return $book;
    }

    // Stub before #39 (fixed data, no database)
    // /**
    //  * Añadir fotos a la ficha de un libro
    //  *
    //  * Se pueden subir hasta 5 fotos de un libro.
    //  */
    // #[Response(status: 403, description: 'El usuario no tiene permiso para esta acción.', type: 'array{message: string}')]
    // public function store(Request $request, int $book)
    // {
    //     $request->validate([
    //         'photos' => ['required', 'array', 'max:5'],
    //         'photos.*' => ['file', 'image'],
    //     ]);
    //
    //     return response()->json([
    //         'data' => [
    //             'id' => 42,
    //             'isbn' => '9788420412146',
    //             'title' => 'Cien años de soledad',
    //             'author' => 'Gabriel García Márquez',
    //             'publisher' => 'Alfaguara',
    //             'publication_year' => 1,
    //             'publication_place' => 'Madrid',
    //             'edition_name' => 'Edición conmemorativa',
    //             'page_count' => 3,
    //             'dimensions' => '21 x 14 cm',
    //             'weight' => 1,
    //             'cover_image_url' => 'https://example.com/storage/cover_image_url.jpg',
    //             'categories' => [
    //                 [
    //                     'code' => 'novel',
    //                     'name' => 'Novela',
    //                 ],
    //             ],
    //             'language' => 'es',
    //             'binding_type' => 'paperback',
    //             'condition' => 'new',
    //             'defects' => ['underlining'],
    //             'is_donation' => true,
    //             'notes' => 'Algún subrayado a lápiz en los primeros capítulos.',
    //             'photos' => [
    //                 [
    //                     'id' => 1,
    //                     'url' => 'https://example.com/storage/url.jpg',
    //                 ],
    //             ],
    //             'status' => 'available',
    //             'distance_km' => 1.2,
    //             'owner' => [
    //                 'id' => 3,
    //                 'username' => 'Ane',
    //                 'photo_url' => 'https://example.com/storage/photo_url.jpg',
    //                 'description' => 'Lectora de novela y ensayo.',
    //                 'languages' => ['es', 'eu'],
    //                 'average_rating' => 4.6,
    //                 'ratings_count' => 5,
    //                 'exchanges_count' => 7,
    //                 'member_since' => '2026-11-15T10:00:00Z',
    //                 'blocked_by_me' => false,
    //             ],
    //             'is_mine' => false,
    //             'created_at' => '2026-11-15T10:00:00Z',
    //         ],
    //     ]);
    // }
    //
    // /**
    //  * Eliminar una foto de la ficha del un libro
    //  */
    // #[Response(status: 403, description: 'El usuario no tiene permiso para esta acción.', type: 'array{message: string}')]
    // #[Response(status: 404, description: 'El recurso no existe o no es visible para el usuario.', type: 'array{message: string}')]
    // public function destroy(int $book, int $photo)
    // {
    //     return response()->noContent();
    // }
}

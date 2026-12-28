import { Component, computed, inject, input, signal } from '@angular/core';
import { toSignal } from '@angular/core/rxjs-interop';
import { RouterLink } from '@angular/router';
import { catchError, of } from 'rxjs';
import { CatalogService } from '../../core/catalog.service';
import { largeCover } from '../../core/cover';

const MAX_BOOKS = 6;

/** The most requested titles, in a row. Shows nothing if there are none or the request fails. */
@Component({
  selector: 'app-popular-books',
  imports: [RouterLink],
  styleUrl: './popular-books.css',
  templateUrl: './popular-books.html',
})
export class PopularBooks {
  /** The title of the book being viewed, to leave it out. */
  readonly except = input('');

  private readonly popular = toSignal(
    inject(CatalogService)
      .popular()
      .pipe(catchError(() => of([]))),
    { initialValue: [] },
  );
  private readonly brokenCovers = signal(new Set<string>());

  protected readonly books = computed(() =>
    this.popular()
      .filter((book) => book.title.toLowerCase() !== this.except().toLowerCase())
      .slice(0, MAX_BOOKS)
      .map((book) => {
        const cover = book.cover_url && largeCover(book.cover_url);
        return {
          ...book,
          cover: cover && !this.brokenCovers().has(cover) ? cover : null,
          link: book.book_id === null ? ['/catalogo'] : ['/libros', book.book_id],
          // Several people have it: the catalogue lists all the copies
          queryParams: book.book_id === null ? { q: book.title } : null,
        };
      }),
  );

  protected discardCover(cover: string): void {
    this.brokenCovers.update((covers) => new Set(covers).add(cover));
  }

  /** Open Library answers with a 1x1 image, not an error, when it doesn't have the cover. */
  protected checkCover(cover: string, event: Event): void {
    if ((event.target as HTMLImageElement).naturalWidth <= 1) this.discardCover(cover);
  }
}

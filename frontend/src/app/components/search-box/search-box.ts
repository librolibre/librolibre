import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { takeUntilDestroyed } from '@angular/core/rxjs-interop';
import { ActivatedRoute, Router } from '@angular/router';
import { Subject, catchError, of, switchMap, timer } from 'rxjs';
import { BusquedaService } from '../../core/busqueda.service';
import { CatalogService } from '../../core/catalog.service';
import { BookSuggestion, BookSuggestions } from '../../core/models';

/** With a single letter almost everything matches. */
const MIN_LETTERS = 2;

/** How long to wait after the last key, so there isn't a request per letter. */
const DEBOUNCE_MS = 300;

/**
 * The header's search box, with suggestions while typing (#187).
 *
 * Pressing Enter, or the last line («Ver los N resultados»), goes to the catalogue with that search. A suggestion opens
 * the book, or searches for its title when several people have it. If the suggestions fail, the box still searches.
 *
 * Keyboard and screen readers follow the ARIA combobox pattern: the focus never leaves the input, and
 * aria-activedescendant says which line is active.
 */
@Component({
  selector: 'app-search-box',
  styleUrl: './search-box.css',
  templateUrl: './search-box.html',
})
export class SearchBox implements OnInit {
  private readonly busqueda = inject(BusquedaService);
  private readonly catalog = inject(CatalogService);
  private readonly router = inject(Router);
  private readonly route = inject(ActivatedRoute);

  protected readonly term = signal('');
  /** The last answer, or null when there is nothing to show (too few letters, or the request failed). */
  protected readonly result = signal<BookSuggestions | null>(null);
  protected readonly open = signal(false);
  /** The line chosen with the arrows: a suggestion, or the last one («Ver los N resultados»). -1: none. */
  protected readonly active = signal(-1);
  private readonly brokenCovers = signal(new Set<string>());

  protected readonly suggestions = computed(() => this.result()?.data ?? []);
  protected readonly total = computed(() => this.result()?.meta.total ?? 0);
  protected readonly visible = computed(() => this.open() && this.result() !== null);
  protected readonly hasOptions = computed(() => this.visible() && this.suggestions().length > 0);

  private readonly typed = new Subject<string>();

  constructor() {
    this.typed
      .pipe(
        // switchMap drops the previous wait or request, so an old answer never replaces a newer one
        switchMap((text) =>
          text.length < MIN_LETTERS
            ? of(null)
            : timer(DEBOUNCE_MS).pipe(
                switchMap(() => this.catalog.autocomplete(text, this.busqueda.filtros())),
                catchError(() => of(null)),
              ),
        ),
        takeUntilDestroyed(),
      )
      .subscribe((result) => {
        this.result.set(result);
        this.active.set(-1);
      });
  }

  ngOnInit(): void {
    this.route.queryParamMap.subscribe((params) => this.term.set(params.get('q') ?? ''));
  }

  protected onInput(event: Event): void {
    this.term.set((event.target as HTMLInputElement).value);
    this.open.set(true);
    this.typed.next(this.term().trim());
  }

  protected onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && this.visible()) {
      // The first Escape only closes the list; without this, the browser would also empty the box
      event.preventDefault();
      this.open.set(false);
      return;
    }

    if ((event.key !== 'ArrowDown' && event.key !== 'ArrowUp') || this.suggestions().length === 0) return;

    event.preventDefault();
    if (!this.open()) {
      this.open.set(true);
      return;
    }

    // The lines and «Ver los N resultados», and -1 in between: back in the box
    const lines = this.suggestions().length + 1;
    const step = event.key === 'ArrowDown' ? 1 : -1;
    this.active.update((current) => ((current + 1 + step + lines + 1) % (lines + 1)) - 1);
  }

  protected submit(event: Event): void {
    event.preventDefault();

    const suggestion = this.visible() ? this.suggestions()[this.active()] : undefined;
    if (suggestion) {
      this.choose(suggestion);
    } else {
      this.search(this.term());
    }
  }

  protected choose(suggestion: BookSuggestion): void {
    if (suggestion.book_id === null) {
      this.term.set(suggestion.title);
      this.search(suggestion.title);
      return;
    }

    this.close();
    this.router.navigate(['/libros', suggestion.book_id]);
  }

  protected search(text: string): void {
    this.close();

    const destination = this.router.createUrlTree(['/catalogo'], {
      queryParams: { q: text.trim() || null },
      queryParamsHandling: 'merge',
    });

    // Si la URL no cambia, el catálogo no recarga: no se muestra el spinner
    if (this.router.serializeUrl(destination) === this.router.url) return;

    // El catálogo apaga el spinner cuando llegan los resultados
    this.busqueda.buscando.set(true);
    this.router.navigateByUrl(destination).then(
      (navigated) => {
        if (!navigated) this.busqueda.buscando.set(false);
      },
      () => this.busqueda.buscando.set(false),
    );
  }

  /** What a screen reader says: without it, the title and the author run together. */
  protected label({ title, author, copies }: BookSuggestion): string {
    return `${title}, de ${author}` + (copies > 1 ? `, ${copies} ejemplares` : '');
  }

  protected hasCover(suggestion: BookSuggestion): boolean {
    return suggestion.cover_url !== null && !this.brokenCovers().has(suggestion.cover_url);
  }

  protected onCoverError(url: string): void {
    this.brokenCovers.update((broken) => new Set(broken).add(url));
  }

  /** Hides the list and forgets any answer still on its way. */
  private close(): void {
    this.open.set(false);
    this.typed.next('');
  }
}

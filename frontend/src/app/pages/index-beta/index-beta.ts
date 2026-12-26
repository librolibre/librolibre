import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { ActivatedRoute, RouterLink } from '@angular/router';
import { Footer } from '../../components/footer/footer';
import { HeaderComponent } from '../../components/header/header';
import { AuthService } from '../../core/auth.service';
import { CatalogService } from '../../core/catalog.service';
import { CatalogBook } from '../../core/models';

interface FeaturedBook {
  id: number;
  title: string;
  author: string;
  cover: string;
  isDonation: boolean;
}

const FEATURED = 8;
const HERO_COVERS = 3;

/**
 * Temporary page (/index-beta): proposal for the new front page. The current one (home-component) is untouched.
 * It has its own colours (index-beta.css, :host) and its own cards, so the other pages don't change.
 */
@Component({
  imports: [Footer, HeaderComponent, RouterLink],
  selector: 'app-index-beta',
  styleUrl: './index-beta.css',
  templateUrl: './index-beta.html',
})
export class IndexBeta implements OnInit {
  private readonly catalogService = inject(CatalogService);
  private readonly auth = inject(AuthService);

  protected readonly suspended =
    inject(ActivatedRoute).snapshot.queryParamMap.get('error') === 'suspended';

  protected readonly loading = signal(true);
  protected readonly failed = signal(false);
  protected readonly total = signal(0);
  protected readonly skeletons = Array.from({ length: FEATURED }, (_, i) => i);

  private readonly books = signal<FeaturedBook[]>([]);
  private readonly brokenCovers = signal<ReadonlySet<number>>(new Set());

  /** Only books with a cover that loads: one without it leaves its place to the next. */
  private readonly withCover = computed(() =>
    this.books().filter((book) => !this.brokenCovers().has(book.id)),
  );
  protected readonly featured = computed(() => this.withCover().slice(0, FEATURED));
  /** The banner shows other books, so none appears twice; with too few of them, no covers there. */
  protected readonly heroBooks = computed(() => {
    const books = this.withCover().slice(FEATURED, FEATURED + HERO_COVERS);
    return books.length === HERO_COVERS ? books : [];
  });

  protected readonly nearby = computed(() => {
    if (!this.auth.isLoggedIn()) return { link: '/login', label: 'Entrar y ver mi zona' };
    if (!this.auth.user()?.location) return { link: '/perfil', label: 'Añadir mi código postal' };
    return { link: '/catalogo', label: 'Buscar cerca de mí' };
  });

  protected readonly genres = [
    { code: 'comic', name: 'Cómic' },
    { code: 'fantasy', name: 'Fantasía' },
    { code: 'young_adult', name: 'Juvenil' },
    { code: 'romance', name: 'Romántica' },
    { code: 'crime', name: 'Novela negra' },
    { code: 'science_fiction', name: 'Ciencia ficción' },
    { code: 'children', name: 'Infantil' },
    { code: 'history', name: 'Historia' },
  ];

  ngOnInit(): void {
    this.load();
  }

  protected load(): void {
    this.loading.set(true);
    this.failed.set(false);

    this.catalogService.getBooks().subscribe({
      next: (res) => {
        this.books.set(res.data.flatMap((book) => this.toFeatured(book)));
        this.total.set(res.meta.total);
        this.loading.set(false);
      },
      error: () => {
        this.failed.set(true);
        this.loading.set(false);
      },
    });
  }

  protected discardCover(id: number): void {
    this.brokenCovers.update((ids) => new Set(ids).add(id));
  }

  /** Open Library answers with a 1x1 image, not an error, when it doesn't have the cover. */
  protected checkCover(id: number, event: Event): void {
    if ((event.target as HTMLImageElement).naturalWidth <= 1) this.discardCover(id);
  }

  private toFeatured(book: CatalogBook): FeaturedBook[] {
    const cover = book.cover_image_url ?? book.cover_url ?? book.photos?.[0]?.url;
    if (!cover) return [];

    return [
      {
        id: book.id,
        title: book.title,
        author: book.author,
        // The medium size (180 px wide) looks blurred on phone screens
        cover: cover.replace(/(covers\.openlibrary\.org\/.+)-M\.jpg$/, '$1-L.jpg'),
        isDonation: !!book.is_donation,
      },
    ];
  }
}

import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { environment } from '../../../environments/environment';
import { CatalogBook } from '../../core/models';
import { IndexBeta } from './index-beta';

const book = (id: number, extra: Partial<CatalogBook> = {}): CatalogBook => ({
  id,
  title: `Libro ${id}`,
  author: `Autor ${id}`,
  cover_url: `https://covers.example/${id}.jpg`,
  ...extra,
});
const books = (count: number) => Array.from({ length: count }, (_, i) => book(i + 1));

describe('IndexBeta', () => {
  let fixture: ComponentFixture<IndexBeta>;
  let http: HttpTestingController;

  beforeEach(async () => {
    localStorage.clear();
    await TestBed.configureTestingModule({
      imports: [IndexBeta],
      providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()],
    }).compileComponents();

    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(IndexBeta);
    fixture.detectChanges();
  });

  afterEach(() => http.verify());

  const element = () => fixture.nativeElement as HTMLElement;
  const texts = (selector: string) =>
    Array.from(element().querySelectorAll(selector)).map((node) => node.textContent!.trim());
  const titles = () => texts('.book .title');
  const heroCovers = () => element().querySelectorAll('.banner-covers img').length;

  function answer(data: CatalogBook[], total = data.length): void {
    http.expectOne(`${environment.apiUrl}/catalog`).flush({ data, meta: { total } });
    fixture.detectChanges();
  }

  function coverEvent(selector: string, name: 'load' | 'error', naturalWidth = 0): void {
    const img = element().querySelector<HTMLImageElement>(selector)!;
    Object.defineProperty(img, 'naturalWidth', { value: naturalWidth });
    img.dispatchEvent(new Event(name));
    fixture.detectChanges();
  }

  it('shows the 8 newest books, 3 others in the banner, and the total', () => {
    answer(books(20), 107);

    expect(titles()).toEqual([1, 2, 3, 4, 5, 6, 7, 8].map((n) => `Libro ${n}`));
    expect(heroCovers()).toBe(3);
    expect(element().querySelector('.count')!.textContent).toContain('107 libros');
  });

  it('skips a book without a cover and shows the next one', () => {
    answer([book(1), book(2, { cover_url: null }), ...books(12).slice(2)]);

    expect(titles()).toEqual([1, 3, 4, 5, 6, 7, 8, 9].map((n) => `Libro ${n}`));
  });

  it('replaces a book whose cover does not load', () => {
    answer(books(12));
    coverEvent('.book img', 'error');

    expect(titles()).toEqual([2, 3, 4, 5, 6, 7, 8, 9].map((n) => `Libro ${n}`));
  });

  it('replaces a book when Open Library answers with its 1x1 image, and keeps a real cover', () => {
    answer(books(12));
    coverEvent('.book img', 'load', 320);
    expect(titles()[0]).toBe('Libro 1');

    coverEvent('.book:nth-child(2) img', 'load', 1);
    expect(titles().slice(0, 2)).toEqual(['Libro 1', 'Libro 3']);
  });

  it('leaves the banner without covers when there are too few books', () => {
    answer(books(9));

    expect(titles().length).toBe(8);
    expect(heroCovers()).toBe(0);
  });

  it('asks Open Library for the large cover and marks the donations', () => {
    answer([
      book(1, { cover_url: 'https://covers.openlibrary.org/b/id/7-M.jpg', is_donation: true }),
      book(2),
    ]);

    expect(element().querySelector<HTMLImageElement>('.book img')!.src).toBe(
      'https://covers.openlibrary.org/b/id/7-L.jpg',
    );
    expect(texts('.badge')).toEqual(['También se dona']);
  });

  it('offers to try again when the books fail to load', () => {
    http
      .expectOne(`${environment.apiUrl}/catalog`)
      .flush(null, { status: 500, statusText: 'Server Error' });
    fixture.detectChanges();
    expect(element().querySelector('.message')!.textContent).toContain('No hemos podido');

    element().querySelector<HTMLButtonElement>('.message button')!.click();
    answer(books(2));
    expect(titles()).toEqual(['Libro 1', 'Libro 2']);
  });

  it('has the shared footer, with a logo that goes to the front page', () => {
    answer([]);

    expect(element().querySelector('app-footer .footer-logo')!.getAttribute('href')).toBe('/');
  });

  it('sends visitors who are not logged in to the login page', () => {
    answer([]);

    expect(element().querySelector('.panel-nearby a')!.getAttribute('href')).toBe('/login');
    expect(texts('.boton-acceso')).toEqual(['Entrar']);
    expect(texts('.empty').length).toBe(1);
  });
});

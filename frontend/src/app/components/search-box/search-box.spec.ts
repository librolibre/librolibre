import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, TestRequest, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';
import { environment } from '../../../environments/environment';
import { BusquedaService } from '../../core/busqueda.service';
import { BookSuggestion } from '../../core/models';
import { SearchBox } from './search-box';

const one: BookSuggestion = {
  title: 'Harry Potter y la cámara secreta',
  author: 'J. K. Rowling',
  cover_url: 'https://covers.example/1.jpg',
  copies: 1,
  book_id: 12,
};
const several: BookSuggestion = {
  title: 'Harry Potter y la piedra filosofal',
  author: 'J. K. Rowling',
  cover_url: null,
  copies: 2,
  book_id: null,
};

describe('SearchBox', () => {
  let fixture: ComponentFixture<SearchBox>;
  let http: HttpTestingController;
  let router: Router;

  beforeEach(async () => {
    vi.useFakeTimers();
    await TestBed.configureTestingModule({
      imports: [SearchBox],
      providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()],
    }).compileComponents();

    http = TestBed.inject(HttpTestingController);
    router = TestBed.inject(Router);
    vi.spyOn(router, 'navigateByUrl').mockResolvedValue(true);
    fixture = TestBed.createComponent(SearchBox);
    fixture.detectChanges();
  });

  afterEach(() => {
    http.verify();
    vi.useRealTimers();
  });

  const element = () => fixture.nativeElement as HTMLElement;
  const input = () => element().querySelector('input')!;
  const options = () => Array.from(element().querySelectorAll<HTMLElement>('[role=option]'));
  const isSuggestion = (url: string) => url === `${environment.apiUrl}/catalog/autocomplete`;

  function type(text: string): void {
    input().value = text;
    input().dispatchEvent(new Event('input'));
    fixture.detectChanges();
  }

  function press(key: string): KeyboardEvent {
    const event = new KeyboardEvent('keydown', { key, cancelable: true, bubbles: true });
    input().dispatchEvent(event);
    fixture.detectChanges();
    return event;
  }

  function enter(): void {
    element().querySelector('form')!.dispatchEvent(new Event('submit', { cancelable: true }));
    fixture.detectChanges();
  }

  function answer(request: TestRequest, data: BookSuggestion[], total = data.length): void {
    request.flush({ data, meta: { total } });
    fixture.detectChanges();
  }

  /** Types, waits, and answers with the two Harry Potter lines. */
  function suggest(): void {
    type('harry');
    vi.advanceTimersByTime(300);
    answer(http.expectOne((r) => isSuggestion(r.url)), [one, several], 3);
  }

  /** Where the router was sent, as text. */
  function destination(): string {
    const calls = vi.mocked(router.navigateByUrl).mock.calls;
    return calls.length === 0 ? '' : calls[calls.length - 1][0].toString();
  }

  // ---------------------------------------------------------------- asking

  it('asks once, 300 ms after the last key', () => {
    type('ha');
    vi.advanceTimersByTime(200);
    type(' harry ');
    vi.advanceTimersByTime(299);
    http.expectNone((r) => isSuggestion(r.url));

    vi.advanceTimersByTime(1);

    const request = http.expectOne((r) => isSuggestion(r.url));
    expect(request.request.params.get('q')).toBe('harry');
  });

  it('does not ask with a single letter', () => {
    type('h');
    vi.advanceTimersByTime(1000);

    http.expectNone((r) => isSuggestion(r.url));
  });

  it('drops the previous request when typing goes on', () => {
    type('harry');
    vi.advanceTimersByTime(300);
    const old = http.expectOne((r) => isSuggestion(r.url));

    type('dune');

    expect(old.cancelled).toBe(true);
    vi.advanceTimersByTime(300);
    answer(http.expectOne((r) => r.params.get('q') === 'dune'), []);
    expect(element().textContent).toContain('No hay libros con «dune»');
  });

  it('counts with the active filters of the catalogue', () => {
    TestBed.inject(BusquedaService).filtros.set({ category: ['novel'], is_donation: true });

    type('harry');
    vi.advanceTimersByTime(300);

    const { params } = http.expectOne((r) => isSuggestion(r.url)).request;
    expect([params.get('category[]'), params.get('is_donation')]).toEqual(['novel', '1']);
  });

  it('still searches when the suggestions fail', () => {
    type('harry');
    vi.advanceTimersByTime(300);
    http.expectOne((r) => isSuggestion(r.url)).flush(null, { status: 500, statusText: 'Error' });
    fixture.detectChanges();
    expect(element().querySelector('.panel')).toBeNull();

    enter();
    expect(destination()).toBe('/catalogo?q=harry');

    // And the next letters ask again
    type('dune');
    vi.advanceTimersByTime(300);
    http.expectOne((r) => isSuggestion(r.url));
  });

  // ---------------------------------------------------------------- the list

  it('shows the books, the copies and the total', () => {
    suggest();

    expect(options().map((option) => option.getAttribute('aria-label') ?? option.textContent?.trim())).toEqual([
      'Harry Potter y la cámara secreta, de J. K. Rowling',
      'Harry Potter y la piedra filosofal, de J. K. Rowling, 2 ejemplares',
      'Ver los 3 resultados',
    ]);
    expect(options()[1].querySelector('.copies')?.textContent).toBe('2 ejemplares');
    expect(options()[0].querySelector('img')).not.toBeNull();
    expect(options()[1].querySelector('img')).toBeNull();
  });

  it('opens the book', () => {
    suggest();
    options()[0].click();
    fixture.detectChanges();

    expect(destination()).toBe('/libros/12');
    expect(options()).toEqual([]);
  });

  it('searches for the title when several people have the book', () => {
    suggest();
    options()[1].click();

    expect(destination()).toBe(`/catalogo?q=${encodeURIComponent(several.title)}`);
  });

  it('«Ver los N resultados» searches for what was typed', () => {
    suggest();
    options()[2].click();

    expect(destination()).toBe('/catalogo?q=harry');
    expect(TestBed.inject(BusquedaService).buscando()).toBe(true);
  });

  it('an answer that arrives after searching does not open the list', () => {
    type('harry');
    vi.advanceTimersByTime(300);
    const request = http.expectOne((r) => isSuggestion(r.url));

    enter();

    expect(request.cancelled).toBe(true);
  });

  // ---------------------------------------------------------------- keyboard

  it('moves with the arrows and opens the active line with Enter', () => {
    suggest();
    expect(input().getAttribute('aria-expanded')).toBe('true');

    press('ArrowDown');
    expect(input().getAttribute('aria-activedescendant')).toBe(options()[0].id);
    expect(options()[0].getAttribute('aria-selected')).toBe('true');

    enter();
    expect(destination()).toBe('/libros/12');
  });

  it('goes round: up from the box is the last line, and down from it is the box again', () => {
    suggest();

    press('ArrowUp');
    expect(input().getAttribute('aria-activedescendant')).toBe(options()[2].id);
    press('ArrowDown');
    expect(input().hasAttribute('aria-activedescendant')).toBe(false);
  });

  it('Escape closes the list without emptying the box, and the arrow opens it again', () => {
    suggest();

    expect(press('Escape').defaultPrevented).toBe(true);
    expect(options()).toEqual([]);
    expect(input().value).toBe('harry');
    expect(input().getAttribute('aria-expanded')).toBe('false');

    press('ArrowDown');
    expect(options().length).toBe(3);
  });

  it('closes when the focus leaves', () => {
    suggest();
    element().querySelector('form')!.dispatchEvent(new FocusEvent('focusout'));
    fixture.detectChanges();

    expect(options()).toEqual([]);
  });
});

import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { PopularBooks } from './popular-books';

describe('PopularBooks', () => {
  let fixture: ComponentFixture<PopularBooks>;
  let page: HTMLElement;

  beforeEach(() => {
    TestBed.configureTestingModule({
      imports: [PopularBooks],
      providers: [provideHttpClient(), provideHttpClientTesting(), provideRouter([])],
    });
    fixture = TestBed.createComponent(PopularBooks);
    fixture.componentRef.setInput('except', 'El hobbit');
    fixture.detectChanges();
    page = fixture.nativeElement;
  });

  const request = () =>
    TestBed.inject(HttpTestingController).expectOne((req) => req.url.endsWith('/catalog/popular'));

  const book = (title: string, more: object = {}) => ({
    title,
    author: 'Nadie',
    cover_url: null,
    copies: 1,
    book_id: 5,
    ...more,
  });

  function answer(data: object[]): void {
    request().flush({ data });
    fixture.detectChanges();
  }

  it('shows 6 titles and leaves out the one being viewed', () => {
    answer(['El Hobbit', 'A', 'B', 'C', 'D', 'E', 'F'].map((title) => book(title)));

    const titles = [...page.querySelectorAll('.title')].map((title) => title.textContent);
    expect(titles).toEqual(['A', 'B', 'C', 'D', 'E', 'F']);
  });

  it('opens the book, or searches for the title when several people have it', () => {
    answer([book('Emma'), book('Drácula', { copies: 2, book_id: null })]);

    const links = [...page.querySelectorAll('a')].map((link) => link.getAttribute('href'));
    expect(links).toEqual(['/libros/5', '/catalogo?q=Dr%C3%A1cula']);
  });

  it('draws a cover when the image fails', () => {
    answer([book('Emma', { cover_url: 'https://covers.openlibrary.org/b/id/7-M.jpg' })]);
    const cover = page.querySelector('img')!;
    expect(cover.getAttribute('src')).toBe('https://covers.openlibrary.org/b/id/7-L.jpg');

    cover.dispatchEvent(new Event('error'));
    fixture.detectChanges();
    expect(page.querySelector('.drawn-cover')?.textContent).toBe('Emma');
  });

  it('shows nothing without books or when the request fails', () => {
    request().flush(null, { status: 500, statusText: 'Error' });
    fixture.detectChanges();

    expect(page.querySelector('section')).toBeNull();
  });
});

import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';
import { of } from 'rxjs';
import { LibroDetalleComponent } from './libro-detalle-component';

describe('LibroDetalleComponent', () => {
  function open(book: object): HTMLElement {
    window.scrollTo = () => {};
    TestBed.configureTestingModule({
      imports: [LibroDetalleComponent],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([]),
        {
          provide: ActivatedRoute,
          useValue: {
            paramMap: of(convertToParamMap({ id: '7' })),
            queryParamMap: of(convertToParamMap({})),
          },
        },
      ],
    });
    const fixture = TestBed.createComponent(LibroDetalleComponent);
    fixture.detectChanges();
    TestBed.inject(HttpTestingController)
      .expectOne((req) => req.url.endsWith('/books/7'))
      .flush({
        data: {
          id: 7,
          title: 'El hobbit',
          author: 'J. R. R. Tolkien',
          owner: { id: 2, username: 'marta', photo_url: null, average_rating: null },
          ...book,
        },
      });
    fixture.detectChanges();
    return fixture.nativeElement;
  }

  it('puts the thumbnails under the photo and asks for the large cover', () => {
    const page = open({
      cover_url: 'https://covers.openlibrary.org/b/id/7-M.jpg',
      photos: [{ id: 1, url: 'https://example.test/foto.jpg' }],
    });

    expect(page.querySelectorAll('.galeria-miniaturas button').length).toBe(2);
    expect(page.querySelector('.imagen-principal')?.getAttribute('src')).toBe(
      'https://covers.openlibrary.org/b/id/7-L.jpg',
    );
  });

  it('enlarges the photo on the same page, with the original cover', () => {
    const showModal = vi.fn();
    HTMLDialogElement.prototype.showModal = showModal;
    const page = open({ cover_url: 'https://covers.openlibrary.org/b/id/7-M.jpg' });

    page.querySelector<HTMLButtonElement>('.btn-ampliar')!.click();

    expect(showModal).toHaveBeenCalledOnce();
    expect(page.querySelector('.ampliada img')?.getAttribute('src')).toBe(
      'https://covers.openlibrary.org/b/id/7.jpg',
    );
  });

  it('goes to the next photo when swiping left, and ignores vertical scrolling', () => {
    const page = open({
      cover_url: 'https://example.test/portada.jpg',
      photos: [{ id: 1, url: 'https://example.test/foto.jpg' }],
    });
    const swipe = (x: number, y: number) => {
      const photo = page.querySelector('.galeria-foto')!;
      const start = { clientX: 200, clientY: 200 };
      const end = { clientX: 200 + x, clientY: 200 + y };
      photo.dispatchEvent(Object.assign(new Event('touchstart'), { touches: [start] }));
      photo.dispatchEvent(Object.assign(new Event('touchend'), { changedTouches: [end] }));
    };

    swipe(-60, 150);
    TestBed.tick();
    expect(page.querySelectorAll('.miniatura-btn')[0].classList).toContain('activa');

    swipe(-120, 10);
    TestBed.tick();
    expect(page.querySelectorAll('.miniatura-btn')[1].classList).toContain('activa');
  });

  it('leaves out the empty fields and draws a cover when there is no image', () => {
    const page = open({ isbn: '9789505470631', publisher: null, is_donation: true });

    expect(page.querySelector('.portada-dibujada')?.textContent).toContain('El hobbit');
    expect(page.querySelector('.ficha-detalles')?.textContent).toContain('ISBN');
    expect(page.querySelector('.ficha-detalles')?.textContent).not.toContain('Editorial');
    expect(page.querySelector('.btn-ofertar')?.textContent?.trim()).toBe('Solicitar donación');
  });
});

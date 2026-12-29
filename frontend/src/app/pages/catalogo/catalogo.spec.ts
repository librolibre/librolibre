import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';
import { RouterTestingHarness } from '@angular/router/testing';
import { CatalogoComponent } from './catalogo';

describe('CatalogoComponent', () => {
  let http: HttpTestingController;
  let fixture: ComponentFixture<unknown>;
  let page: HTMLElement;

  beforeEach(async () => {
    window.scrollTo = () => {};
    TestBed.configureTestingModule({
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([{ path: 'catalogo', component: CatalogoComponent }]),
      ],
    });
    http = TestBed.inject(HttpTestingController);
  });

  async function open(url: string): Promise<void> {
    const harness = await RouterTestingHarness.create(url);
    fixture = harness.fixture;
    page = harness.routeNativeElement!;
    http
      .expectOne((r) => r.url.endsWith('/categories'))
      .flush({
        data: [
          { code: 'fantasy', name: 'Fantasía' },
          { code: 'horror', name: 'Terror' },
        ],
      });
    http
      .expectOne((r) => r.url.endsWith('/languages'))
      .flush({
        data: [
          { code: 'es', name: 'Español' },
          { code: 'eu', name: 'Euskera' },
        ],
      });
    answer();
  }

  /** Answers the last search and returns the values it sent for a filter. */
  function answer(filter = 'category'): string[] | null {
    fixture.detectChanges();
    const request = http.match((r) => r.url.endsWith('/catalog')).at(-1)!;
    request.flush({
      data: [{ id: 1, title: 'Dune', binding_type: { code: 'pocket', name: 'Bolsillo' } }],
      meta: { total: 1, last_page: 1 },
    });
    fixture.detectChanges();
    return request.request.params.getAll(`${filter}[]`);
  }

  function option(name: string): HTMLInputElement {
    return [...page.querySelectorAll('label')]
      .find((label) => label.textContent!.trim() === name)!
      .querySelector('input')!;
  }

  it('finds the books of several categories, and of all when none is left', async () => {
    await open('/catalogo');

    option('Fantasía').click();
    expect(answer()).toEqual(['fantasy']);
    option('Terror').click();
    expect(answer()).toEqual(['fantasy', 'horror']);
    option('Fantasía').click();
    expect(answer()).toEqual(['horror']);

    page.querySelector<HTMLButtonElement>('.cat-btn')!.click();
    expect(answer()).toBeNull();
    expect(option('Terror').checked).toBe(false);
  });

  it('sends the languages and the formats as lists', async () => {
    await open('/catalogo');

    option('Español').click();
    answer();
    option('Euskera').click();
    expect(answer('language')).toEqual(['es', 'eu']);
    option('Bolsillo').click();
    expect(answer('binding_type')).toEqual(['pocket']);
  });

  it('keeps the ticked categories when searching after arriving from a category link', async () => {
    await open('/catalogo?category=fantasy');
    expect(option('Fantasía').checked).toBe(true);
    option('Terror').click();
    answer();

    await TestBed.inject(Router).navigateByUrl('/catalogo?category=fantasy&q=dune');
    expect(answer()).toEqual(['fantasy', 'horror']);
  });

  it('closes the filters and then goes to the top of the results', async () => {
    await open('/catalogo');
    const filters = page.querySelector('#panel-filtros')!;
    const openWhenScrolling: boolean[] = [];
    page.querySelector('.resultados')!.scrollIntoView = () =>
      openWhenScrolling.push(filters.classList.contains('abierta'));

    page.querySelector<HTMLButtonElement>('.btn-filtros-movil')!.click();
    fixture.detectChanges();
    expect(filters.classList).toContain('abierta');

    page.querySelector<HTMLButtonElement>('.btn-ver-resultados')!.click();
    await fixture.whenStable();
    expect(openWhenScrolling).toEqual([false]);
  });
});

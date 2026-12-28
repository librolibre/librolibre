import { provideHttpClient } from '@angular/common/http';
import { provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { CatalogoComponent } from './catalogo';

describe('CatalogoComponent', () => {
  it('closes the filters and then goes to the top of the results', async () => {
    window.scrollTo = () => {};
    TestBed.configureTestingModule({
      imports: [CatalogoComponent],
      providers: [provideHttpClient(), provideHttpClientTesting(), provideRouter([])],
    });
    const fixture = TestBed.createComponent(CatalogoComponent);
    fixture.detectChanges();
    const page: HTMLElement = fixture.nativeElement;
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

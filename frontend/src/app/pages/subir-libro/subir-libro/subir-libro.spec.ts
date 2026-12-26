import { provideHttpClient } from '@angular/common/http';
import { provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { SubirLibro } from './subir-libro';

describe('SubirLibro', () => {
  let component: SubirLibro;
  let fixture: ComponentFixture<SubirLibro>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [SubirLibro],
      providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()],
    }).compileComponents();

    fixture = TestBed.createComponent(SubirLibro);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });

  it('starts without a language and asks for one when publishing', async () => {
    const element = fixture.nativeElement as HTMLElement;
    const select = element.querySelector<HTMLSelectElement>('select[formControlName="language"]')!;
    expect(select.value).toBe('');

    element.querySelector('.subir form')!.dispatchEvent(new Event('submit'));
    await fixture.whenStable();

    expect(select.closest('label')!.textContent).toContain('Elige el idioma.');
  });
});

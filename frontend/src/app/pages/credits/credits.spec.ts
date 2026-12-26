import { provideHttpClient } from '@angular/common/http';
import { provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { Credits } from './credits';

describe('Credits', () => {
  it('names the author of Hero Patterns, links its licence and says what we changed (CC BY 4.0)', () => {
    localStorage.clear();
    TestBed.configureTestingModule({
      imports: [Credits],
      providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()],
    });
    const fixture = TestBed.createComponent(Credits);
    fixture.detectChanges();

    const items = Array.from((fixture.nativeElement as HTMLElement).querySelectorAll('li'));
    const item = items.find((li) => li.querySelector('.name')?.textContent === 'Hero Patterns')!;

    expect(item.textContent).toContain('Steve Schoger');
    expect(item.textContent).toContain('Hemos cambiado los colores');
    expect(item.querySelector('.license')!.getAttribute('href')).toContain(
      'creativecommons.org/licenses/by/4.0',
    );
  });
});

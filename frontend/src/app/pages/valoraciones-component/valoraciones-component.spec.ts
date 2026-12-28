import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';
import { of } from 'rxjs';
import { AuthService } from '../../core/auth.service';
import { OwnUser } from '../../core/models';
import { ValoracionesComponent } from './valoraciones-component';

describe('ValoracionesComponent', () => {
  function open(viewer: Partial<OwnUser> | null, average: number | null, total: number): string {
    TestBed.configureTestingModule({
      imports: [ValoracionesComponent],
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
    TestBed.inject(AuthService).user.set(viewer as OwnUser | null);
    const fixture = TestBed.createComponent(ValoracionesComponent);
    fixture.detectChanges();

    const http = TestBed.inject(HttpTestingController);
    http
      .match((req) => req.url.endsWith('/users/7'))
      .forEach((req) =>
        req.flush({ data: { id: 7, username: 'gorka', photo_url: null, average_rating: average } }),
      );
    http
      .expectOne((req) => req.url.includes('/users/7/ratings'))
      .flush({ data: [], meta: { total, last_page: 1 } });
    fixture.detectChanges();

    const summary: HTMLElement = fixture.nativeElement.querySelector('.resumen-media');
    return summary.textContent!.replace(/\s+/g, ' ').trim();
  }

  it("shows the profile's average, not the viewer's", () => {
    expect(open({ id: 1, average_rating: 3 }, 4.5, 2)).toBe('4,5 de 5 · 2 valoraciones');
  });

  it('shows the average to visitors too', () => {
    expect(open(null, 2, 1)).toBe('2,0 de 5 · 1 valoración');
  });

  it("says there are no ratings when the profile has none, whatever the viewer's average", () => {
    expect(open({ id: 1, average_rating: 3 }, null, 0)).toBe('Sin valoraciones aún');
  });
});

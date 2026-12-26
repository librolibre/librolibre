import { provideHttpClient } from '@angular/common/http';
import { provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap, provideRouter } from '@angular/router';
import { of } from 'rxjs';
import { Mensajes } from './mensajes';

describe('Mensajes', () => {
  let fixture: ComponentFixture<Mensajes>;

  function open(params: { id?: string }): HTMLElement {
    TestBed.configureTestingModule({
      imports: [Mensajes],
      providers: [
        provideRouter([]),
        provideHttpClient(),
        provideHttpClientTesting(),
        {
          provide: ActivatedRoute,
          useValue: {
            paramMap: of(convertToParamMap(params)),
            queryParamMap: of(convertToParamMap({})),
          },
        },
      ],
    });
    fixture = TestBed.createComponent(Mensajes);
    fixture.detectChanges();
    return fixture.nativeElement;
  }

  it('without a conversation, a phone shows the list', () => {
    const page = open({});

    expect(page.querySelector('.con-chat')).toBeNull();
    expect(page.querySelector('.volver')).toBeNull();
  });

  it('with a conversation, a phone shows it with a link back to the list', () => {
    const page = open({ id: '5' });

    expect(page.querySelector('.con-chat app-conversacion')).not.toBeNull();
    expect(page.querySelector('.volver')!.getAttribute('href')).toBe('/mensajes');
  });
});

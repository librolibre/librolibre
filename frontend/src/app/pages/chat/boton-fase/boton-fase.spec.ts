import { provideHttpClient } from '@angular/common/http';
import { provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { Offer } from '../../../core/models';
import { BotonFase } from './boton-fase';

const YO = 3;
const NEREA = 10;

function solicitud(cambios: Partial<Offer> = {}): Offer {
  return {
    id: 27,
    type: 'donation',
    status: 'pending',
    requester: { id: YO, username: 'Alejandro', photo_url: null },
    owner: { id: NEREA, username: 'Nerea', photo_url: null },
    requested_book: { id: 23, title: 'Matilda', cover_url: null, photos: [] },
    offered_book: null,
    chat_read_only: false,
    unread_messages: 0,
    delivery_confirmed_by_me: null,
    delivery_confirmed_by_other: null,
    can_rate: false,
    ...cambios,
  } as unknown as Offer;
}

describe('BotonFase', () => {
  let fixture: ComponentFixture<BotonFase>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [BotonFase],
      providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()],
    }).compileComponents();
    fixture = TestBed.createComponent(BotonFase);
  });

  function pintar(s: Offer, miId: number): string {
    fixture.componentRef.setInput('solicitud', s);
    fixture.componentRef.setInput('miId', miId);
    fixture.detectChanges();
    return fixture.nativeElement.textContent;
  }

  it('pending: the owner can accept', () => {
    expect(pintar(solicitud(), NEREA)).toContain('Aceptar');
  });

  it('pending: whoever asked for the book waits', () => {
    const texto = pintar(solicitud(), YO);
    expect(texto).toContain('Esperando respuesta');
    expect(texto).not.toContain('Aceptar');
  });

  it('accepted: both can confirm the handover', () => {
    expect(pintar(solicitud({ status: 'accepted', delivery_confirmed_by_me: false }), YO)).toContain(
      'Confirmar entrega',
    );
  });

  it('accepted and already confirmed: shows it instead of the button', () => {
    expect(pintar(solicitud({ status: 'accepted', delivery_confirmed_by_me: true }), YO)).toContain(
      'Entrega confirmada',
    );
  });

  it('completed and not rated yet: rate the other person', () => {
    expect(pintar(solicitud({ status: 'completed', can_rate: true }), YO)).toContain('Valorar a Nerea');
  });

  it('completed and already rated: nothing to do', () => {
    expect(pintar(solicitud({ status: 'completed', can_rate: false }), YO).trim()).toBe('');
  });
});
import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ActivatedRoute, convertToParamMap } from '@angular/router';
import { environment } from '../../../environments/environment';
import { Message, Offer } from '../../core/models';
import { Chat } from './chat';

const api = environment.apiUrl;

function offer(overrides: Partial<Offer> = {}): Offer {
  return {
    id: 15,
    type: 'trade',
    status: 'pending',
    requested_book: { id: 44, title: 'Una corte de rosas y espinas', cover_url: null },
    offered_book: { id: 9, title: 'El nombre del viento', cover_url: null },
    requester: { id: 3, username: 'Itziar', photo_url: null },
    owner: { id: 2, username: 'Paula', photo_url: null },
    message: null,
    chat_read_only: false,
    unread_messages: 1,
    expires_at: null,
    created_at: '2026-12-18T10:00:00Z',
    ...overrides,
  };
}

const card: Message = {
  id: 1,
  offer_id: 15,
  type: 'offer_created',
  payload: null,
  sender: null,
  body: null,
  created_at: '2026-12-18T10:00:00Z',
};

const text: Message = {
  id: 2,
  offer_id: 15,
  type: 'text',
  payload: null,
  sender: { id: 3, username: 'Itziar', photo_url: null },
  body: '¿Quedamos el sábado?',
  created_at: '2026-12-18T10:05:00Z',
};

describe('Chat', () => {
  let fixture: ComponentFixture<Chat>;
  let http: HttpTestingController;

  /** Creates the screen and answers the requests it makes when it opens. */
  async function open(theOffer = offer(), messages: Message[] = [text, card]): Promise<void> {
    await TestBed.configureTestingModule({
      imports: [Chat],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        { provide: ActivatedRoute, useValue: { snapshot: { paramMap: convertToParamMap({ id: '15' }) } } },
      ],
    }).compileComponents();

    fixture = TestBed.createComponent(Chat);
    http = TestBed.inject(HttpTestingController);
    fixture.detectChanges();

    http.expectOne(`${api}/offers/15`).flush({ data: theOffer });
    // Newest first, as the API sends them
    http
      .expectOne(`${api}/offers/15/messages`)
      .flush({ data: messages, meta: { path: '', per_page: 20, next_cursor: null, prev_cursor: null } });
    http.expectOne(`${api}/offers/15/messages/read`).flush(null, { status: 204, statusText: 'No Content' });
    // No Reverb in the tests: the screen falls back to polling
    http.expectOne(`${api}/broadcasting/config`).flush({ data: null });

    fixture.detectChanges();
  }

  function page(): string {
    return (fixture.nativeElement as HTMLElement).textContent ?? '';
  }

  afterEach(() => http.verify());

  it('shows the messages oldest first, the cards as a line of text', async () => {
    await open();

    const items = Array.from((fixture.nativeElement as HTMLElement).querySelectorAll('li')).map((li) => li.textContent ?? '');
    expect(items[0]).toContain('Solicitud enviada');
    expect(items[1]).toContain('Itziar:');
    expect(items[1]).toContain('¿Quedamos el sábado?');
    expect(page()).toContain('no disponible');
  });

  it('sends a message and adds it to the list', async () => {
    await open();
    const textarea = (fixture.nativeElement as HTMLElement).querySelector('textarea')!;
    textarea.value = '  Sí, a las 11  ';
    textarea.dispatchEvent(new Event('input'));
    fixture.detectChanges();

    (fixture.nativeElement as HTMLElement).querySelector('form')!.dispatchEvent(new Event('submit'));

    const request = http.expectOne((r) => r.method === 'POST' && r.url === `${api}/offers/15/messages`);
    expect(request.request.body).toEqual({ body: 'Sí, a las 11' });
    request.flush({ data: { ...text, id: 3, body: 'Sí, a las 11' } }, { status: 201, statusText: 'Created' });
    fixture.detectChanges();

    expect(page()).toContain('Sí, a las 11');
    expect(textarea.value).toBe('');
  });

  it('shows the server message when sending fails', async () => {
    await open();
    const textarea = (fixture.nativeElement as HTMLElement).querySelector('textarea')!;
    textarea.value = 'Hola';
    textarea.dispatchEvent(new Event('input'));
    fixture.detectChanges();

    (fixture.nativeElement as HTMLElement).querySelector('form')!.dispatchEvent(new Event('submit'));
    http
      .expectOne((r) => r.method === 'POST' && r.url === `${api}/offers/15/messages`)
      .flush({ message: 'No puedes escribir a este usuario.', code: 'USER_BLOCKED' }, { status: 409, statusText: 'Conflict' });
    fixture.detectChanges();

    expect(page()).toContain('No puedes escribir a este usuario.');
  });

  it('read-only: no box to write in, and an explanation', async () => {
    await open(offer({ status: 'cancelled', chat_read_only: true }));

    expect((fixture.nativeElement as HTMLElement).querySelector('textarea')).toBeNull();
    expect(page()).toContain('Esta conversación está cerrada');
  });
});

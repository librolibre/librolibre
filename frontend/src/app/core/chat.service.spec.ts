import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { TestBed } from '@angular/core/testing';
import { environment } from '../../environments/environment';
import { ChatService } from './chat.service';
import { Message } from './models';

const api = environment.apiUrl;

const message: Message = {
  id: 7,
  offer_id: 15,
  type: 'text',
  payload: null,
  sender: { id: 3, username: 'Ane', photo_url: null },
  body: 'Hola',
  created_at: '2026-12-18T10:00:00Z',
};

describe('ChatService', () => {
  let service: ChatService;
  let http: HttpTestingController;

  beforeEach(() => {
    TestBed.configureTestingModule({
      providers: [provideHttpClient(), provideHttpClientTesting()],
    });
    service = TestBed.inject(ChatService);
    http = TestBed.inject(HttpTestingController);
  });

  afterEach(() => http.verify());

  it('asks for the newest page without a cursor', () => {
    service.messages(15).subscribe();

    const request = http.expectOne(`${api}/offers/15/messages`);
    expect(request.request.method).toBe('GET');
    expect(request.request.params.has('cursor')).toBe(false);
    request.flush({ data: [], meta: { path: '', per_page: 20, next_cursor: null, prev_cursor: null } });
  });

  it('asks for older messages with the cursor', () => {
    service.messages(15, 'abc').subscribe();

    const request = http.expectOne((r) => r.url === `${api}/offers/15/messages`);
    expect(request.request.params.get('cursor')).toBe('abc');
    request.flush({ data: [], meta: { path: '', per_page: 20, next_cursor: null, prev_cursor: null } });
  });

  it('sends a message and returns it without the data wrapper', () => {
    let sent: Message | undefined;
    service.send(15, 'Hola').subscribe((m) => (sent = m));

    const request = http.expectOne(`${api}/offers/15/messages`);
    expect(request.request.method).toBe('POST');
    expect(request.request.body).toEqual({ body: 'Hola' });
    request.flush({ data: message }, { status: 201, statusText: 'Created' });

    expect(sent).toEqual(message);
  });

  it('marks the chat as read', () => {
    service.markRead(15).subscribe();

    const request = http.expectOne(`${api}/offers/15/messages/read`);
    expect(request.request.method).toBe('POST');
    request.flush(null, { status: 204, statusText: 'No Content' });
  });

  it('without Reverb on the server, listen() fails at once and the status says unavailable', () => {
    let failed = false;
    service.listen(15).subscribe({ error: () => (failed = true) });

    http.expectOne(`${api}/broadcasting/config`).flush({ data: null });

    expect(failed).toBe(true);
    expect(service.status()).toBe('unavailable');
  });
});

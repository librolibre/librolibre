import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';
import { environment } from '../../../environments/environment';
import { AuthService } from '../../core/auth.service';
import { OwnUser } from '../../core/models';
import { Privacy } from './privacy';

const url = `${environment.apiUrl}/me/privacy-consent`;

describe('Privacy', () => {
  let fixture: ComponentFixture<Privacy>;
  let http: HttpTestingController;
  let navigate: ReturnType<typeof vi.spyOn>;

  function open(privacyAccepted: boolean): void {
    localStorage.clear();
    TestBed.configureTestingModule({
      imports: [Privacy],
      providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()],
    });
    TestBed.inject(AuthService).user.set({
      username: 'usuario-abc',
      privacy_accepted: privacyAccepted,
    } as OwnUser);
    navigate = vi.spyOn(TestBed.inject(Router), 'navigateByUrl').mockResolvedValue(true);
    http = TestBed.inject(HttpTestingController);
    fixture = TestBed.createComponent(Privacy);
    document.body.appendChild(fixture.nativeElement);
    fixture.detectChanges();
  }

  const element = () => fixture.nativeElement as HTMLElement;
  const error = () => element().querySelector('.usuario-error')!.textContent;

  function accept(username?: string): void {
    if (username !== undefined) {
      const input = element().querySelector('input')!;
      input.value = username;
      input.dispatchEvent(new Event('input'));
    }
    element()
      .querySelector('form')!
      .dispatchEvent(new Event('submit', { cancelable: true }));
    fixture.detectChanges();
  }

  afterEach(() => http.verify());

  it('sends the username chosen and goes to the front page', () => {
    open(false);
    accept(' Iñaki_90 ');

    const request = http.expectOne(url);
    expect(request.request.body).toEqual({ username: 'Iñaki_90' });
    request.flush(null, { status: 204, statusText: 'No Content' });

    expect(TestBed.inject(AuthService).user()).toEqual({
      username: 'Iñaki_90',
      privacy_accepted: true,
    });
    expect(navigate).toHaveBeenCalledWith('/');
  });

  it('asks for a valid username before sending anything', () => {
    open(false);

    accept();
    expect(error()).toBe('Elige un nombre de usuario.');
    expect(document.activeElement).toBe(element().querySelector('input'));
    accept('An');
    expect(error()).toContain('entre 3 y 20');
    accept('Ane López');
    expect(error()).toContain('sin espacios');
  });

  it('shows why the API rejects a username and lets them try another', () => {
    open(false);
    accept('Ane');
    const message = 'Ese nombre de usuario ya está cogido.';
    http
      .expectOne(url)
      .flush({ errors: { username: [message] } }, { status: 422, statusText: 'Unprocessable' });
    fixture.detectChanges();

    expect(error()).toBe(message);
    expect(navigate).not.toHaveBeenCalled();
    accept('Ane2');
    http.expectOne(url);
  });

  it('does not ask again once accepted', () => {
    open(true);

    expect(element().querySelector('input')).toBeNull();
    accept();
    expect(navigate).toHaveBeenCalledWith('/');
  });
});

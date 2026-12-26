import { provideHttpClient } from '@angular/common/http';
import { HttpTestingController, provideHttpClientTesting } from '@angular/common/http/testing';
import { Component } from '@angular/core';
import { TestBed } from '@angular/core/testing';
import { Router, provideRouter } from '@angular/router';
import { RouterTestingHarness } from '@angular/router/testing';
import { environment } from '../../environments/environment';
import { AuthCallback } from '../pages/auth-callback/auth-callback';
import { Privacy } from '../pages/privacy/privacy';
import { authGuard } from './auth.guard';
import { loginGuard } from './login.guard';

@Component({ template: '' })
class Page {}

describe('Going back to the page after logging in', () => {
  let harness: RouterTestingHarness;
  let http: HttpTestingController;

  /** A page load: everything starts again except what the browser stores. */
  async function load(url: string): Promise<void> {
    TestBed.resetTestingModule();
    TestBed.configureTestingModule({
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        provideRouter([
          { path: '', component: Page },
          { path: 'login', component: Page, canActivate: [loginGuard] },
          { path: 'auth/callback', component: AuthCallback },
          { path: 'privacidad', component: Privacy, canActivate: [authGuard] },
          { path: 'catalogo', component: Page },
          { path: 'libros/:id', component: Page },
          { path: 'subir-libro', component: Page, canActivate: [authGuard] },
        ]),
      ],
    });
    http = TestBed.inject(HttpTestingController);
    harness = await RouterTestingHarness.create(url);
  }

  const url = () => TestBed.inject(Router).url;

  async function returnFromGoogle(privacyAccepted = true): Promise<void> {
    await load('/auth/callback?code=abc');
    http
      .expectOne(`${environment.apiUrl}/auth/token`)
      .flush({ token: 't', is_new_user: false, user: { privacy_accepted: privacyAccepted } });
    await harness.fixture.whenStable();
  }

  beforeEach(() => {
    localStorage.clear();
    sessionStorage.clear();
  });
  afterEach(() => localStorage.clear());

  it('goes back to the page they were on, with its search', async () => {
    await load('/catalogo?q=dune&category=fantasy');
    await harness.navigateByUrl('/login');
    await returnFromGoogle();

    expect(url()).toBe('/catalogo?q=dune&category=fantasy');
  });

  it('opens the page that asked for a login, not the one before it', async () => {
    await load('/libros/5');
    await harness.navigateByUrl('/subir-libro');
    expect(url()).toBe('/login');
    await returnFromGoogle();

    expect(url()).toBe('/subir-libro');
  });

  it('keeps the page if /login is reloaded', async () => {
    await load('/libros/5');
    await harness.navigateByUrl('/login');
    await load('/login');
    await returnFromGoogle();

    expect(url()).toBe('/libros/5');
  });

  it('takes a new user back after choosing a username', async () => {
    await load('/libros/5');
    await harness.navigateByUrl('/login');
    await returnFromGoogle(false);
    expect(url()).toBe('/privacidad');

    const page = harness.routeNativeElement!;
    const input = page.querySelector('input')!;
    input.value = 'Ane';
    input.dispatchEvent(new Event('input'));
    page.querySelector('form')!.dispatchEvent(new Event('submit', { cancelable: true }));
    http.expectOne(`${environment.apiUrl}/me/privacy-consent`).flush(null);
    await harness.fixture.whenStable();

    expect(url()).toBe('/libros/5');
  });

  it('goes home when they come from home, without the error of a cancelled login', async () => {
    await load('/libros/5');
    await harness.navigateByUrl('/login');
    await load('/?error=cancelled');
    await harness.navigateByUrl('/login');
    await returnFromGoogle();

    expect(url()).toBe('/');
  });

  it('goes home when /login is opened directly', async () => {
    await load('/login');
    await returnFromGoogle();

    expect(url()).toBe('/');
  });
});

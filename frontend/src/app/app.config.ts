import { provideHttpClient, withInterceptors } from '@angular/common/http';
import {
  ApplicationConfig,
  inject,
  provideAppInitializer,
  provideBrowserGlobalErrorListeners,
} from '@angular/core';
import {
  NavigationError,
  provideRouter,
  withNavigationErrorHandler,
  withViewTransitions,
} from '@angular/router';
import { catchError, of } from 'rxjs';
import { routes } from './app.routes';
import { AuthService } from './core/auth.service';
import { authInterceptor } from './core/auth.interceptor';

const RECARGA_KEY = 'librolibre.recarga';

/**
 * Tras un despliegue, una pestaña abierta pide archivos que ya no existen: se recarga en la página pedida.
 * Solo una vez cada 10 segundos, para no recargar sin fin.
 */
function recargarSiFaltaCodigo({ error, url }: NavigationError): void {
  const faltaCodigo = /dynamically imported module|importing a module script/i.test(error?.message);
  const ultima = Number(sessionStorage.getItem(RECARGA_KEY));
  if (!faltaCodigo || Date.now() - ultima < 10_000) return;

  sessionStorage.setItem(RECARGA_KEY, String(Date.now()));
  location.assign(url);
}

export const appConfig: ApplicationConfig = {
  providers: [
    provideBrowserGlobalErrorListeners(),
    provideRouter(routes, withViewTransitions(), withNavigationErrorHandler(recargarSiFaltaCodigo)),
    // HttpClient for the whole app; the interceptor adds the token to every API call
    provideHttpClient(withInterceptors([authInterceptor])),
    // Con token guardado (p. ej. tras recargar), carga el usuario al arrancar para que la
    // cabecera tenga la foto también en páginas públicas, que no pasan por authGuard
    provideAppInitializer(() => {
      const auth = inject(AuthService);
      return auth.isLoggedIn() && !auth.user()
        ? auth.loadMe().pipe(catchError(() => of(null)))
        : undefined;
    }),
  ],
};

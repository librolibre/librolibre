import { provideHttpClient, withInterceptors } from '@angular/common/http';
import {
  ApplicationConfig,
  inject,
  provideAppInitializer,
  provideBrowserGlobalErrorListeners,
} from '@angular/core';
import { provideRouter, withViewTransitions} from '@angular/router';
import { catchError, of } from 'rxjs';
import { routes } from './app.routes';
import { AuthService } from './core/auth.service';
import { authInterceptor } from './core/auth.interceptor';

export const appConfig: ApplicationConfig = {
  providers: [
    provideBrowserGlobalErrorListeners(),
    provideRouter(routes, withViewTransitions()),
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

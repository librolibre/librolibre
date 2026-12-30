import { inject } from '@angular/core';
import { CanActivateFn, RedirectCommand, Router } from '@angular/router';
import { catchError, map, of } from 'rxjs';
import { AuthService } from './auth.service';
import { OwnUser } from './models';

// /** For pages that need a session (profile, my books…): without a token, back to home. */
// export const authGuard: CanActivateFn = () => {
//   const auth = inject(AuthService);
//   return auth.isLoggedIn() ? true : inject(Router).parseUrl('/');
// };

// Sin sesión, a /login; sin aceptar la política, a /privacidad (#24) - Laurence
export const authGuard: CanActivateFn = (_route, state) => {
  const auth = inject(AuthService);
  const router = inject(Router);

  // loginGuard saves returnUrl
  const toLogin = new RedirectCommand(router.parseUrl('/login'), {
    state: { returnUrl: state.url },
  });

  if (!auth.isLoggedIn()) {
    return state.url === '/privacidad' ? true : toLogin;
  }

  const check = (user: OwnUser) => {
    if (user.privacy_accepted || state.url === '/privacidad') return true;
    auth.rememberPage(state.url);
    return router.parseUrl('/privacidad');
  };

  const user = auth.user();
  return user
    ? check(user)
    : auth.loadMe().pipe(
        map(check),
        catchError(() => of(toLogin)),
      );
};

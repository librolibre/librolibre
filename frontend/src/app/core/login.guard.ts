import { inject } from '@angular/core';
import { CanActivateFn, Router } from '@angular/router';
import { AuthService } from './auth.service';

/**
 * On /login: remembers the page the user comes from, to go back there after Google.
 * If authGuard sent them here, that's the page they wanted to open. On a reload there is no previous page.
 */
export const loginGuard: CanActivateFn = () => {
  const router = inject(Router);
  const wanted = router.currentNavigation()?.extras.state?.['returnUrl'];

  if (wanted || router.navigated) {
    inject(AuthService).rememberPage(wanted ?? router.url);
  }
  return true;
};

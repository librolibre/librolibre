import { HttpErrorResponse } from '@angular/common/http';
import { Component, ElementRef, inject, signal, viewChild } from '@angular/core';
import { FormControl, ReactiveFormsModule, Validators } from '@angular/forms';
import { Router } from '@angular/router';
import { AuthService } from '../../core/auth.service';

/** First login: the user must accept the privacy policy and choose their username. */
@Component({
  selector: 'app-privacy',
  standalone: true,
  imports: [ReactiveFormsModule],
  templateUrl: './privacy.html',
  styleUrl: './privacy.css',
})
export class Privacy {
  private readonly auth = inject(AuthService);
  private readonly router = inject(Router);

  /** Visitors, and whoever opens the page again after accepting, only read the policy. */
  protected readonly onlyReading = this.auth.user()?.privacy_accepted ?? true;

  protected readonly username = new FormControl('', {
    nonNullable: true,
    validators: [
      Validators.required,
      Validators.minLength(3),
      Validators.maxLength(20),
      Validators.pattern(/^[\p{Script=Latin}0-9._-]+$/u),
    ],
  });
  private readonly input = viewChild<ElementRef<HTMLInputElement>>('usernameInput');
  protected readonly saving = signal(false);
  protected readonly error = signal<string | null>(null);

  accept(): void {
    if (this.onlyReading) {
      this.router.navigateByUrl('/');
      return;
    }
    if (this.saving()) return;

    this.username.setValue(this.username.value.trim());
    if (this.username.invalid) {
      this.showError(this.invalidMessage());
      return;
    }

    this.saving.set(true);
    this.error.set(null);
    this.auth.acceptPrivacy(this.username.value).subscribe({
      next: () => this.router.navigateByUrl(this.auth.takeReturnUrl()),
      error: (response: HttpErrorResponse) => {
        this.saving.set(false);
        this.showError(
          response.error?.errors?.username?.[0] ?? 'No se ha podido guardar. Inténtalo de nuevo.',
        );
      },
    });
  }

  /** On a phone the button is always on screen, so the field may not be: focusing it scrolls to it. */
  private showError(message: string): void {
    this.error.set(message);
    this.input()?.nativeElement.focus();
  }

  private invalidMessage(): string {
    if (this.username.hasError('required')) return 'Elige un nombre de usuario.';
    if (this.username.hasError('pattern')) {
      return 'Usa solo letras, números, puntos, guiones y guiones bajos, sin espacios.';
    }
    return 'El nombre de usuario debe tener entre 3 y 20 caracteres.';
  }
}

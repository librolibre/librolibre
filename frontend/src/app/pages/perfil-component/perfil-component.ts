import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { DomSanitizer, SafeResourceUrl } from '@angular/platform-browser';
import { ActivatedRoute, Router } from '@angular/router';
import { Footer } from '../../components/footer/footer';
import { HeaderComponent } from '../../components/header/header';
import { PerfilNav } from '../../components/perfil-nav/perfil-nav';
import { AuthService } from '../../core/auth.service';
import { OwnUser } from '../../core/models';
import { PerfilService } from '../../core/perfil.service';

@Component({
  imports: [HeaderComponent, Footer, ReactiveFormsModule, PerfilNav],
  selector: 'app-perfil-component',
  styleUrl: './perfil-component.css',
  templateUrl: './perfil-component.html',
})
export class PerfilComponent implements OnInit {
  protected readonly auth = inject(AuthService);
  private readonly perfilService = inject(PerfilService);
  private readonly fb = inject(FormBuilder);
  private readonly router = inject(Router);
  private readonly sanitizer = inject(DomSanitizer);

  protected readonly eliminando = signal(false);
  protected readonly confirmarEliminacion = signal(false);

  protected readonly guardando = signal(false);
  protected readonly mensaje = signal<string | null>(null);
  protected readonly avatarPreview = signal<string | null>(null);
  protected readonly ubicacion = signal<{ latitude: number; longitude: number } | null>(null);

  protected readonly mapaUrl = computed<SafeResourceUrl>(() => {
    const loc = this.ubicacion();
    // Si el usuario tiene coordenadas guardadas las centra; si no, centra en Bilbao por defecto
    const lat = loc?.latitude ?? 43.266;
    const lon = loc?.longitude ?? -2.935;
    const d = 0.006;
    const url = `https://www.openstreetmap.org/export/embed.html?bbox=${lon - d}%2C${lat - d}%2C${lon + d}%2C${lat + d}&layer=mapnik&marker=${lat}%2C${lon}`;
    return this.sanitizer.bypassSecurityTrustResourceUrl(url);
  });

  private readonly route = inject(ActivatedRoute);
  protected readonly routeUserId = signal<number | null>(null);
  protected readonly esPropio = computed(
    () => !this.routeUserId() || this.routeUserId() === this.auth.user()?.id,
  );

  protected readonly form = this.fb.nonNullable.group({
    username: [{ value: '', disabled: true }],
    description: [''],
    email: [{ value: '', disabled: true }],
    postal_code: [''],
  });

  ngOnInit(): void {
    this.route.paramMap.subscribe((params) => {
      const idParam = params.get('id');
      const id = idParam ? Number(idParam) : null;
      this.routeUserId.set(id);

      if (this.esPropio()) {
        this.form.enable();
        this.form.controls.email.disable(); // el email sigue bloqueado
        this.form.controls.username.disable(); // permanente: se elige en /privacidad

        const actual = this.auth.user();
        if (actual) this.rellenarFormulario(actual);

        this.perfilService.getMe().subscribe({
          next: (usuario) => this.rellenarFormulario(usuario),
        });
      } else if (id) {
        this.form.disable();
        this.perfilService.getUser(id).subscribe({
          next: (usuario) => {
            this.form.patchValue({
              username: usuario.username ?? '',
              description: usuario.description ?? '',
              email: '',
              postal_code: usuario.postal_code ?? '',
            });
            this.avatarPreview.set(usuario.photo_url ?? null);
            this.ubicacion.set(usuario.location ?? null);
          },
        });
      }
    });
  }

  private rellenarFormulario(usuario: OwnUser): void {
    this.form.patchValue({
      username: usuario.username ?? '',
      description: usuario.description ?? '',
      email: usuario.email ?? '',
      postal_code: usuario.postal_code ?? '',
    });

    this.avatarPreview.set(usuario.photo_url);
    this.ubicacion.set(usuario.location);
  }

  onFotoSeleccionada(event: Event): void {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0];
    if (!file) return;

    const reader = new FileReader();
    reader.onload = () => this.avatarPreview.set(reader.result as string);
    reader.readAsDataURL(file);

    this.perfilService.updatePhoto(file).subscribe({
      next: () => this.mostrarMensaje('Foto actualizada'),
      error: () => this.mostrarMensaje('Error al subir la foto'),
    });
  }

  abrirConfirmacionEliminar(): void {
    this.confirmarEliminacion.set(true);
  }

  cancelarEliminacion(): void {
    if (this.eliminando()) return;
    this.confirmarEliminacion.set(false);
  }

  eliminarCuenta(): void {
    if (this.eliminando()) return;
    this.eliminando.set(true);

    this.perfilService.deleteMe().subscribe({
      next: () => {
        const finalizar = () => this.router.navigateByUrl('/');
        this.auth.logout().subscribe({ complete: finalizar, error: finalizar });
      },
      error: (err) => {
        this.eliminando.set(false);
        this.confirmarEliminacion.set(false);
        this.mostrarMensaje(
          err?.error?.message ||
            'No se pudo eliminar la cuenta. Revisa si tienes intercambios activos.',
        );
      },
    });
  }

  guardar(): void {
    if (this.guardando()) return;
    this.guardando.set(true);

    const raw = this.form.getRawValue();
    const cp = raw.postal_code.trim();

    // Si borró el código postal, limpiamos también location
    if (!cp) {
      this.ubicacion.set(null);
      this.enviarActualizacion(raw.description || null, null, null);
      return;
    }

    this.perfilService.buscarCoordenadasPorCp(cp).subscribe({
      next: (location) => {
        if (!location) {
          this.guardando.set(false);
          this.mostrarMensaje('No se encontró ese código postal en España');
          return;
        }

        this.ubicacion.set(location);
        this.enviarActualizacion(raw.description || null, cp, location);
      },
      error: () => {
        this.guardando.set(false);
        this.mostrarMensaje('No se pudo verificar el código postal');
      },
    });
  }

  private enviarActualizacion(
    description: string | null,
    postal_code: string | null,
    location: { latitude: number; longitude: number } | null,
  ): void {
    this.perfilService.updateMe({ description, postal_code, location }).subscribe({
      next: () => {
        this.guardando.set(false);
        this.mostrarMensaje('Perfil actualizado correctamente');
      },
      error: () => {
        this.guardando.set(false);
        this.mostrarMensaje('No se pudieron guardar los cambios');
      },
    });
  }

  private mostrarMensaje(texto: string): void {
    this.mensaje.set(texto);
    setTimeout(() => this.mensaje.set(null), 3500);
  }

  logout(): void {
    const goHome = () => this.router.navigateByUrl('/');
    this.auth.logout().subscribe({ complete: goHome, error: goHome });
  }
}

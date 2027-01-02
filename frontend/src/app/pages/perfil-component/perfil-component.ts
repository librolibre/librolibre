import { Component, OnInit, computed, inject, signal } from '@angular/core';
import { FormBuilder, ReactiveFormsModule } from '@angular/forms';
import { ActivatedRoute, Router, RouterLink } from '@angular/router';
import { finalize } from 'rxjs';
import { Footer } from '../../components/footer/footer';
import { GoogleMap } from '../../components/google-map/google-map';
import { HeaderComponent } from '../../components/header/header';
import { ModalDenuncia } from '../../components/modal-denuncia/modal-denuncia';
import { PerfilNav } from '../../components/perfil-nav/perfil-nav';
import { AuthService } from '../../core/auth.service';
import { AvisoService } from '../../core/aviso.service';
import { BloqueosService } from '../../core/bloqueos.service';
import { LatLng } from '../../core/google-maps.service';
import { OwnUser, UpdatePerfilDto, UserSummary } from '../../core/models';
import { PerfilService } from '../../core/perfil.service';
import { AdminAviso } from '../admin/shared/admin-aviso/admin-aviso';

const nombresIdiomas = new Intl.DisplayNames('es', { type: 'language' });

function nombreIdioma(codigo: string): string {
  if (codigo === 'zz') return 'Otro idioma';
  const nombre = nombresIdiomas.of(codigo) ?? codigo;
  return nombre.charAt(0).toUpperCase() + nombre.slice(1);
}

@Component({
  imports: [
    HeaderComponent,
    Footer,
    ReactiveFormsModule,
    RouterLink,
    PerfilNav,
    GoogleMap,
    AdminAviso,
    ModalDenuncia,
  ],
  selector: 'app-perfil-component',
  styleUrl: './perfil-component.css',
  templateUrl: './perfil-component.html',
})
export class PerfilComponent implements OnInit {
  protected readonly auth = inject(AuthService);
  private readonly perfilService = inject(PerfilService);
  private readonly bloqueos = inject(BloqueosService);
  private readonly avisos = inject(AvisoService);
  private readonly fb = inject(FormBuilder);
  private readonly router = inject(Router);

  protected readonly eliminando = signal(false);
  protected readonly confirmarEliminacion = signal(false);

  protected readonly guardando = signal(false);
  protected readonly mensaje = signal<string | null>(null);
  protected readonly avatarPreview = signal<string | null>(null);

  /** El usuario del perfil cuando no es el propio. */
  protected readonly otro = signal<OwnUser | null>(null);
  protected readonly idiomas = computed(() => (this.otro()?.languages ?? []).map(nombreIdioma));
  protected readonly noEncontrado = signal(false);
  protected readonly denunciando = signal(false);

  /** Las personas que he bloqueado; null mientras se cargan. */
  protected readonly bloqueados = signal<UserSummary[] | null>(null);
  protected readonly cambiandoBloqueo = signal(false);

  /** El centro del círculo del mapa; null si todavía no hay código postal. */
  protected readonly zona = computed<LatLng | null>(() => {
    const ubicacion = this.auth.user()?.location;
    return ubicacion ? { lat: ubicacion.latitude, lng: ubicacion.longitude } : null;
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
        const actual = this.auth.user();
        if (actual) this.rellenarFormulario(actual);

        this.perfilService.getMe().subscribe({
          next: (usuario) => this.rellenarFormulario(usuario),
        });
        this.bloqueos.bloqueados().subscribe({
          next: (usuarios) => this.bloqueados.set(usuarios),
          error: () => this.avisos.error('No se han podido cargar los usuarios bloqueados.'),
        });
      } else if (id) {
        this.otro.set(null);
        this.noEncontrado.set(false);
        this.perfilService.getUser(id).subscribe({
          next: (usuario) => this.otro.set(usuario),
          error: () => this.noEncontrado.set(true),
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

  protected cambiarBloqueo(usuario: UserSummary, bloquear: boolean): void {
    if (this.cambiandoBloqueo()) return;
    this.cambiandoBloqueo.set(true);

    const peticion = bloquear
      ? this.bloqueos.bloquear(usuario.id)
      : this.bloqueos.desbloquear(usuario.id);

    peticion.pipe(finalize(() => this.cambiandoBloqueo.set(false))).subscribe({
      next: () => {
        this.otro.update((otro) => otro && { ...otro, blocked_by_me: bloquear });
        this.bloqueados.update((lista) => lista && lista.filter(({ id }) => id !== usuario.id));
        this.avisos.exito(
          bloquear
            ? `Has bloqueado a ${usuario.username}.`
            : `Has desbloqueado a ${usuario.username}.`,
        );
      },
      error: (err) =>
        this.avisos.error(err?.error?.message ?? 'No se ha podido cambiar el bloqueo.'),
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

    const { description, postal_code } = this.form.getRawValue();
    const cp = postal_code.trim() || null;
    const usuario = this.auth.user();
    const datos: UpdatePerfilDto = { description: description || null };

    // Solo si cambia o aún no hay ubicación: Laravel busca las coordenadas del código postal; sin él, se borran también
    if (cp !== usuario?.postal_code || !usuario.location) {
      datos.postal_code = cp;
      if (!cp) datos.location = null;
    }

    this.perfilService.updateMe(datos).subscribe({
      next: () => {
        this.guardando.set(false);
        this.mostrarMensaje('Perfil actualizado correctamente');
      },
      error: (err) => {
        this.guardando.set(false);
        this.mostrarMensaje(
          err?.error?.errors?.postal_code
            ? 'No encontramos ese código postal.'
            : 'No se pudieron guardar los cambios',
        );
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

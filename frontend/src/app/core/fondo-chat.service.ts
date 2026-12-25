import { Injectable, computed, signal } from '@angular/core';
import { FONDOS_CHAT, ID_FOTO_PROPIA } from '../pages/chat/utils/fondos-chat';
import { reducirImagen } from '../pages/chat/utils/reducir-imagen';

const CLAVE_FONDO = 'librolibre.chat.fondo';
const CLAVE_FOTO = 'librolibre.chat.foto';

function leer(clave: string): string | null {
  try {
    return localStorage.getItem(clave);
  } catch {
    return null;
  }
}

function guardar(clave: string, valor: string): boolean {
  try {
    localStorage.setItem(clave, valor);
    return true;
  } catch {
    return false;
  }
}

@Injectable({ providedIn: 'root' })
export class FondoChatService {
  readonly fondoId = signal(leer(CLAVE_FONDO) ?? 'predeterminado');
  readonly fotoPropia = signal<string | null>(leer(CLAVE_FOTO));

  readonly css = computed(() => {
    const foto = this.fotoPropia();
    if (this.fondoId() === ID_FOTO_PROPIA && foto) {
      return `center / cover no-repeat url("${foto}")`;
    }
    return (FONDOS_CHAT.find((f) => f.id === this.fondoId()) ?? FONDOS_CHAT[0]).css;
  });

  elegir(id: string): void {
    this.fondoId.set(id);
    guardar(CLAVE_FONDO, id);
  }

  async ponerFoto(archivo: File): Promise<string | null> {
    try {
      const foto = await reducirImagen(archivo);
      this.fotoPropia.set(foto);
      this.elegir(ID_FOTO_PROPIA);
      return guardar(CLAVE_FOTO, foto)
        ? null
        : 'La foto se verá ahora, pero no se ha podido guardar para la próxima vez.';
    } catch (error) {
      return error instanceof Error ? error.message : 'No se ha podido usar esa foto.';
    }
  }
}
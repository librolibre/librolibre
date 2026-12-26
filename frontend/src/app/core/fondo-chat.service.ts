import { Injectable, computed, effect, signal } from '@angular/core';
import { FONDOS_CHAT, ID_FOTO_PROPIA } from '../pages/chat/utils/fondos-chat';
import { reducirImagen } from '../pages/chat/utils/reducir-imagen';
import { TEMAS_CHAT } from '../pages/chat/utils/temas-chat';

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

  private readonly fondo = computed(
    () => FONDOS_CHAT.find((f) => f.id === this.fondoId()) ?? FONDOS_CHAT[0],
  );

  readonly css = computed(() => {
    const foto = this.fotoPropia();
    if (this.fondoId() === ID_FOTO_PROPIA && foto) {
      return `center / cover no-repeat url("${foto}")`;
    }
    return this.fondo().css;
  });

  readonly tema = computed(() =>
    this.fondoId() === ID_FOTO_PROPIA ? TEMAS_CHAT.original : TEMAS_CHAT[this.fondo().tema],
   );

  constructor() {
    effect(() => {
      const t = this.tema();
      const estilo = document.documentElement.style;
      estilo.setProperty('--chat-mia-fondo', t.miaFondo);
      estilo.setProperty('--chat-mia-borde', t.miaBorde);
      estilo.setProperty('--chat-mia-texto', t.miaTexto);
      estilo.setProperty('--chat-suya-fondo', t.suyaFondo);
      estilo.setProperty('--chat-suya-texto', t.suyaTexto);
      estilo.setProperty('--chat-acento', t.acento);
    });
  }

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
import {
  Component,
  ElementRef,
  Injector,
  afterNextRender,
  computed,
  effect,
  inject,
  input,
  output,
  signal,
  viewChild,
} from '@angular/core';
import { Message } from '../../../core/models';
import { BurbujaMensaje } from '../burbuja-mensaje/burbuja-mensaje';
import { TarjetaEvento } from '../tarjeta-evento/tarjeta-evento';
import { etiquetaDia, mismoDia } from '../utils/fechas-chat';
import { FondoChatService } from '../../../core/fondo-chat.service';

type Entrada =
  | { clave: string; tipo: 'dia'; texto: string }
  | { clave: string; tipo: 'nuevos' }
  | { clave: string; tipo: 'evento'; mensaje: Message }
  | { clave: string; tipo: 'texto'; mensaje: Message; mia: boolean; mostrarHora: boolean };

const CINCO_MINUTOS = 5 * 60 * 1000;
const MARGEN_FINAL = 80;

@Component({
  selector: 'app-hilo-mensajes',
  host: {'[style.background]': 'fondo.css()'},
  imports: [BurbujaMensaje, TarjetaEvento],
  templateUrl: './hilo-mensajes.html',
  styleUrl: './hilo-mensajes.css',
})
export class HiloMensajes {
  /** Oldest first. */
  readonly mensajes = input.required<Message[]>();
  readonly miId = input<number | null>(null);
  readonly noLeidos = input(0);
  readonly hayAnteriores = input(false);
  readonly cargandoAnteriores = input(false);

  readonly cargarAnteriores = output<void>();

  private readonly injector = inject(Injector);
  protected readonly fondo = inject(FondoChatService);
  private readonly contenedor = viewChild.required<ElementRef<HTMLElement>>('contenedor');
  protected readonly hayNuevosAbajo = signal(false);

  private primerId: number | null = null;
  private ultimoId: number | null = null;

  protected readonly entradas = computed<Entrada[]>(() => {
    const lista = this.mensajes();
    const yo = this.miId();
    const primerNoLeido = this.indicePrimerNoLeido(lista, yo, this.noLeidos());
    const resultado: Entrada[] = [];

    lista.forEach((mensaje, i) => {
      const anterior = lista[i - 1];
      if (!anterior || !mismoDia(anterior.created_at, mensaje.created_at)) {
        resultado.push({ clave: `dia-${mensaje.id}`, tipo: 'dia', texto: etiquetaDia(mensaje.created_at) });
      }
      if (i === primerNoLeido) {
        resultado.push({ clave: 'nuevos', tipo: 'nuevos' });
      }
      if (mensaje.type !== 'text') {
        resultado.push({ clave: `m-${mensaje.id}`, tipo: 'evento', mensaje });
        return;
      }
      resultado.push({
        clave: `m-${mensaje.id}`,
        tipo: 'texto',
        mensaje,
        mia: mensaje.sender?.id === yo,
        mostrarHora: !this.siguienteEsDelMismoGrupo(mensaje, lista[i + 1]),
      });
    });

    return resultado;
  });

  constructor() {
    effect(() => {
      const lista = this.mensajes();
      const el = this.contenedor().nativeElement;

      const primero = lista[0]?.id ?? null;
      const ultimo = lista.at(-1)?.id ?? null;
      const esPrimeraCarga = this.ultimoId === null && ultimo !== null;
      const llegaronAnteriores = primero !== null && this.primerId !== null && primero < this.primerId;
      const llegaronNuevos = ultimo !== null && this.ultimoId !== null && ultimo > this.ultimoId;
      const ultimoEsMio = lista.at(-1)?.sender?.id === this.miId();
      const estabaAbajo = el.scrollHeight - el.scrollTop - el.clientHeight < MARGEN_FINAL;
      const alturaAntes = el.scrollHeight;
      const scrollAntes = el.scrollTop;

      this.primerId = primero;
      this.ultimoId = ultimo;

      afterNextRender(
        () => {
          if (esPrimeraCarga) {
            this.bajar();
          } else if (llegaronAnteriores) {
            el.scrollTop = scrollAntes + (el.scrollHeight - alturaAntes);
          } else if (llegaronNuevos) {
            if (estabaAbajo || ultimoEsMio) {
              this.bajar(true);
            } else {
              this.hayNuevosAbajo.set(true);
            }
          }
        },
        { injector: this.injector },
      );
    });
  }

  protected alHacerScroll(): void {
    const el = this.contenedor().nativeElement;
    if (el.scrollHeight - el.scrollTop - el.clientHeight < MARGEN_FINAL) {
      this.hayNuevosAbajo.set(false);
    }
  }

  protected bajar(suave = false): void {
    const el = this.contenedor().nativeElement;
    el.scrollTo({ top: el.scrollHeight, behavior: suave ? 'smooth' : 'auto' });
    this.hayNuevosAbajo.set(false);
  }

  private siguienteEsDelMismoGrupo(mensaje: Message, siguiente: Message | undefined): boolean {
    if (!siguiente || siguiente.type !== 'text' || siguiente.sender?.id !== mensaje.sender?.id) {
      return false;
    }
    const separacion = new Date(siguiente.created_at).getTime() - new Date(mensaje.created_at).getTime();
    return separacion < CINCO_MINUTOS && mismoDia(mensaje.created_at, siguiente.created_at);
  }

  private indicePrimerNoLeido(lista: Message[], yo: number | null, noLeidos: number): number {
    if (noLeidos <= 0) {
      return -1;
    }
    let cuenta = 0;
    for (let i = lista.length - 1; i >= 0; i--) {
      const m = lista[i];
      if (m.type === 'text' && m.sender?.id !== yo) {
        cuenta++;
        if (cuenta === noLeidos) {
          return i;
        }
      }
    }
    return -1;
  }
}

import { AfterViewInit, Component, ElementRef, OnDestroy, output, signal, viewChild } from '@angular/core';
import { BrowserMultiFormatReader, IScannerControls } from '@zxing/browser';
import { BarcodeFormat, DecodeHintType } from '@zxing/library';
import { esIsbnValido, limpiarIsbn } from '../utils/isbn';

@Component({
  selector: 'app-escaner-isbn',
  templateUrl: './escaner-isbn.html',
  styleUrl: './escaner-isbn.css',
  host: { '(document:keydown.escape)': 'cerrar.emit()' },
})
export class EscanerIsbn implements AfterViewInit, OnDestroy {
  readonly leido = output<string>();
  readonly cerrar = output<void>();

  private readonly video = viewChild.required<ElementRef<HTMLVideoElement>>('video');
  private readonly lector: BrowserMultiFormatReader;
  private controles: IScannerControls | null = null;
  private destruido = false;

  protected readonly abriendo = signal(true);
  protected readonly error = signal<string | null>(null);
  protected readonly aviso = signal<string | null>(null);

  protected readonly camaras = signal<MediaDeviceInfo[]>([]);
  protected readonly indiceCamara = signal(0);

  constructor() {
    const pistas = new Map();
    pistas.set(DecodeHintType.POSSIBLE_FORMATS, [BarcodeFormat.EAN_13]);
    pistas.set(DecodeHintType.TRY_HARDER, true);
    this.lector = new BrowserMultiFormatReader(pistas);
  }

  async ngAfterViewInit(): Promise<void> {
    const arrancada = await this.arrancar({ facingMode: 'environment' });
    if (arrancada) {
      await this.cargarCamaras();
    }
  }

  ngOnDestroy(): void {
    this.destruido = true;
    this.parar();
  }

  protected async cambiarCamara(): Promise<void> {
    const lista = this.camaras();
    if (lista.length < 2) {
      return;
    }
    const siguiente = (this.indiceCamara() + 1) % lista.length;
    this.indiceCamara.set(siguiente);
    this.parar();
    this.abriendo.set(true);
    this.aviso.set(null);
    await this.arrancar({ deviceId: { exact: lista[siguiente].deviceId } });
  }

  private async arrancar(camara: MediaTrackConstraints): Promise<boolean> {
    const restricciones: MediaStreamConstraints = {
      video: {
        ...camara,
        width: { ideal: 1920 },
        height: { ideal: 1080 },
        advanced: [{ focusMode: 'continuous' } as MediaTrackConstraintSet],
      },
    };

    try {
      const controles = await this.lector.decodeFromConstraints(
        restricciones,
        this.video().nativeElement,
        (resultado) => {
          if (!resultado) {
            return;
          }
          const isbn = limpiarIsbn(resultado.getText());
          if (esIsbnValido(isbn)) {
            this.parar();
            this.leido.emit(isbn);
          } else {
            this.aviso.set('Ese código no es de un libro. Busca el que empieza por 978 o 979.');
          }
        },
      );

      if (this.destruido) {
        controles.stop();
        return false;
      }
      this.controles = controles;
      this.abriendo.set(false);
      return true;
    } catch (e) {
      this.abriendo.set(false);
      this.error.set(this.mensajeError(e));
      return false;
    }
  }

  private async cargarCamaras(): Promise<void> {
    const todas = await BrowserMultiFormatReader.listVideoInputDevices();
    const traseras = todas.filter((c) => /back|rear|trasera|environment/i.test(c.label));
    const lista = traseras.length > 0 ? traseras : todas;
    this.camaras.set(lista);

    const pista = (this.video().nativeElement.srcObject as MediaStream | null)?.getVideoTracks()[0];
    const actual = pista?.getSettings().deviceId;
    const indice = lista.findIndex((c) => c.deviceId === actual);
    this.indiceCamara.set(indice >= 0 ? indice : 0);
  }

  private parar(): void {
    this.controles?.stop();
    this.controles = null;
  }

  private mensajeError(e: unknown): string {
    if (!window.isSecureContext) {
      return 'La cámara solo funciona en localhost o con https.';
    }
    const nombre = e instanceof DOMException ? e.name : '';
    if (nombre === 'NotAllowedError') {
      return 'No has dado permiso para usar la cámara. Actívalo en el candado de la barra de direcciones.';
    }
    if (nombre === 'NotFoundError' || nombre === 'OverconstrainedError') {
      return 'No hemos encontrado ninguna cámara en este dispositivo.';
    }
    return 'No se ha podido abrir la cámara. Escribe el ISBN a mano.';
  }
}

import {
  Component,
  DestroyRef,
  ElementRef,
  afterNextRender,
  effect,
  inject,
  input,
  output,
  signal,
  viewChild,
} from '@angular/core';
import {
  GoogleMap as Map,
  GoogleMapsApi,
  GoogleMapsService,
  LatLng,
  MapItem,
} from '../../core/google-maps.service';

export interface MapPoint extends LatLng {
  /** Read out by screen readers and shown when hovering. */
  title: string;
  /** The number inside the marker. */
  count: number;
}

/** Our locations are rounded to about 1 km, so an area is a circle of that size and never an exact point. */
const AREA_RADIUS = 1000;
/** Without this, a single marker would be shown at street level. */
const MAX_ZOOM = 14;

/** A Google map with an approximate area, or with markers that can be pressed. */
@Component({
  selector: 'app-google-map',
  template: `
    <div #canvas class="canvas"></div>
    @if (failed()) {
      <p role="status">No se ha podido cargar el mapa.</p>
    }
  `,
  styleUrl: './google-map.css',
})
export class GoogleMap {
  readonly area = input<LatLng | null>(null);
  readonly points = input<MapPoint[]>([]);
  readonly pointSelected = output<MapPoint>();

  protected readonly failed = signal(false);

  private readonly maps = inject(GoogleMapsService);
  private readonly canvas = viewChild.required<ElementRef<HTMLElement>>('canvas');
  private readonly ready = signal<{ api: GoogleMapsApi; map: Map } | null>(null);
  private items: MapItem[] = [];

  constructor() {
    let destroyed = false;
    inject(DestroyRef).onDestroy(() => (destroyed = true));

    afterNextRender(async () => {
      try {
        const api = await this.maps.load();
        if (!destroyed) this.ready.set({ api, map: this.createMap(api) });
      } catch {
        this.failed.set(true);
      }
    });

    effect(() => {
      const ready = this.ready();
      const area = this.area();
      const points = this.points();
      if (ready) this.draw(ready.api, ready.map, area, points);
    });
  }

  private createMap(api: GoogleMapsApi): Map {
    return new api.Map(this.canvas().nativeElement, {
      center: { lat: 40.2, lng: -3.7 },
      zoom: 5,
      maxZoom: MAX_ZOOM,
      disableDefaultUI: true,
      zoomControl: !this.area(),
      clickableIcons: false,
      gestureHandling: 'cooperative',
    });
  }

  private draw(api: GoogleMapsApi, map: Map, area: LatLng | null, points: MapPoint[]): void {
    this.items.forEach((item) => item.setMap(null));
    this.items = [];

    const color = getComputedStyle(this.canvas().nativeElement).getPropertyValue('--verde').trim();

    if (area) {
      const circle = new api.Circle({
        map,
        center: area,
        radius: AREA_RADIUS,
        clickable: false,
        fillColor: color,
        fillOpacity: 0.25,
        strokeColor: color,
        strokeWeight: 2,
      });
      this.items.push(circle);
      map.fitBounds(circle.getBounds(), 8);
    }

    if (points.length) {
      const bounds = new api.LatLngBounds();
      for (const point of points) {
        bounds.extend(point);
        this.items.push(this.marker(api, map, point, color));
      }
      map.fitBounds(bounds, 48);
    }
  }

  private marker(api: GoogleMapsApi, map: Map, point: MapPoint, color: string): MapItem {
    const marker = new api.Marker({
      map,
      position: point,
      title: point.title,
      optimized: false, // a real element, so it can be reached with the keyboard
      label: { text: String(point.count), color: '#fff', fontSize: '13px', fontWeight: '700' },
      icon: {
        path: api.SymbolPath.CIRCLE,
        scale: 17,
        fillColor: color,
        fillOpacity: 1,
        strokeColor: '#fff',
        strokeWeight: 2,
      },
    });
    marker.addListener('click', () => this.pointSelected.emit(point));
    return marker;
  }
}

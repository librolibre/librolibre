import { HttpClient } from '@angular/common/http';
import { Injectable, inject } from '@angular/core';
import { firstValueFrom } from 'rxjs';
import { environment } from '../../environments/environment';
import { ApiData } from './models';

export interface LatLng {
  lat: number;
  lng: number;
}

export interface Bounds {
  extend(point: LatLng): Bounds;
}

export interface GoogleMap {
  fitBounds(bounds: Bounds, padding?: number): void;
}

export interface MapItem {
  setMap(map: GoogleMap | null): void;
  addListener(event: 'click', handler: () => void): void;
}

type Options = Record<string, unknown>;

/** Only the parts of Google Maps we use, instead of installing its types. */
export interface GoogleMapsApi {
  Map: new (element: HTMLElement, options: Options) => GoogleMap;
  Marker: new (options: Options) => MapItem;
  Circle: new (options: Options) => MapItem & { getBounds(): Bounds };
  LatLngBounds: new () => Bounds;
  SymbolPath: { CIRCLE: number };
}

declare global {
  interface Window {
    google?: { maps: GoogleMapsApi };
    onGoogleMapsReady?: () => void;
  }
}

/** Downloads Google Maps once, the first time a page shows a map. */
@Injectable({ providedIn: 'root' })
export class GoogleMapsService {
  private readonly http = inject(HttpClient);
  private api: Promise<GoogleMapsApi> | null = null;

  load(): Promise<GoogleMapsApi> {
    this.api ??= this.download().catch((error) => {
      this.api = null; // so the next map tries again
      throw error;
    });
    return this.api;
  }

  private async download(): Promise<GoogleMapsApi> {
    const { data } = await firstValueFrom(
      this.http.get<ApiData<{ key: string } | null>>(`${environment.apiUrl}/maps/config`),
    );
    if (!data) throw new Error('GOOGLE_MAPS_BROWSER_KEY is not set');

    return new Promise((resolve, reject) => {
      window.onGoogleMapsReady = () => resolve(window.google!.maps);

      const params = new URLSearchParams({
        key: data.key,
        language: 'es',
        region: 'ES',
        loading: 'async',
        libraries: 'maps,marker',
        callback: 'onGoogleMapsReady',
      });
      const script = document.createElement('script');
      script.src = `https://maps.googleapis.com/maps/api/js?${params}`;
      script.onerror = () => {
        script.remove();
        reject(new Error('Google Maps could not be downloaded'));
      };
      document.head.append(script);
    });
  }
}

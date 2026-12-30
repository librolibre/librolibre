import { Component, computed, input, linkedSignal } from '@angular/core';
import { RouterLink } from '@angular/router';
import { GoogleMap, MapPoint } from '../../../components/google-map/google-map';
import { MapMarker } from '../../../core/models';

interface Place extends MapPoint {
  books: MapMarker[];
}

/** The catalogue on a map: a marker for each place, and the books there when it is pressed. */
@Component({
  selector: 'app-catalog-map',
  imports: [GoogleMap, RouterLink],
  templateUrl: './catalog-map.html',
  styleUrl: './catalog-map.css',
})
export class CatalogMap {
  readonly markers = input.required<MapMarker[]>();
  readonly loading = input(false);

  /** Several books share a place: locations are rounded, and an owner can have more than one. */
  protected readonly places = computed(() => {
    const places = new Map<string, Place>();
    for (const book of this.markers()) {
      const { latitude: lat, longitude: lng } = book.location;
      const key = `${lat},${lng}`;
      const place = places.get(key) ?? { lat, lng, title: '', count: 0, books: [] };
      place.books.push(book);
      place.count = place.books.length;
      place.title = place.count === 1 ? book.title : `${place.count} libros`;
      places.set(key, place);
    }
    return [...places.values()];
  });

  /** Closed again when the filters bring other books. */
  protected readonly selected = linkedSignal<Place[], Place | null>({
    source: this.places,
    computation: () => null,
  });

  protected select(point: MapPoint): void {
    this.selected.set(point as Place);
  }
}

import { Component } from '@angular/core';
import { Footer } from '../../components/footer/footer';
import { HeaderComponent } from '../../components/header/header';

interface Credit {
  name: string;
  url: string;
  author: string;
  license: string;
  licenseUrl: string;
  use: string;
}

const MIT = { license: 'MIT', licenseUrl: 'https://opensource.org/license/mit' };
const APACHE = {
  license: 'Apache 2.0',
  licenseUrl: 'https://www.apache.org/licenses/LICENSE-2.0',
};
const OFL = { license: 'SIL Open Font License 1.1', licenseUrl: 'https://openfontlicense.org' };

/** Credits and licences of the data, artwork and libraries the app uses. */
@Component({
  selector: 'app-credits',
  imports: [Footer, HeaderComponent],
  templateUrl: './credits.html',
  styleUrl: './credits.css',
})
export class Credits {
  protected readonly groups: { title: string; credits: Credit[] }[] = [
    {
      title: 'Datos y servicios',
      credits: [
        {
          name: 'Open Library',
          url: 'https://openlibrary.org',
          author: 'Internet Archive',
          license: 'Datos abiertos',
          licenseUrl: 'https://openlibrary.org/developers/licensing',
          use: 'Datos y portadas de los libros. Los derechos de cada portada son de sus titulares.',
        },
        {
          name: 'OpenStreetMap',
          url: 'https://www.openstreetmap.org',
          author: '© Colaboradores de OpenStreetMap',
          license: 'ODbL 1.0',
          licenseUrl: 'https://www.openstreetmap.org/copyright/es',
          use: 'Mapa del perfil.',
        },
        {
          name: 'Google Maps Platform',
          url: 'https://mapsplatform.google.com',
          author: 'Google',
          license: 'Condiciones de Google Maps',
          licenseUrl: 'https://cloud.google.com/maps-platform/terms',
          use: 'Ubicación aproximada a partir del código postal.',
        },
      ],
    },
    {
      title: 'Ilustraciones y tipografías',
      credits: [
        {
          name: 'Hero Patterns',
          url: 'https://heropatterns.com',
          author: 'Steve Schoger',
          license: 'CC BY 4.0',
          licenseUrl: 'https://creativecommons.org/licenses/by/4.0/deed.es',
          use: 'Fondos del chat. Hemos cambiado los colores y la opacidad.',
        },
        {
          name: 'Fluent Emoji',
          url: 'https://github.com/microsoft/fluentui-emoji',
          author: 'Microsoft Corporation',
          ...MIT,
          use: 'Fotos de perfil de los usuarios de prueba.',
        },
        {
          name: 'Inter',
          url: 'https://github.com/rsms/inter',
          author: 'The Inter Project Authors',
          ...OFL,
          use: 'Tipografía de los textos.',
        },
        {
          name: 'Instrument Serif',
          url: 'https://github.com/Instrument/instrument-serif',
          author: 'The Instrument Serif Project Authors',
          ...OFL,
          use: 'Tipografía de los títulos.',
        },
      ],
    },
    {
      title: 'Librerías de la web',
      credits: [
        { name: 'Angular', url: 'https://angular.dev', author: 'Google', ...MIT, use: 'Interfaz.' },
        {
          name: 'RxJS',
          url: 'https://rxjs.dev',
          author: 'Ben Lesh y colaboradores',
          ...APACHE,
          use: 'Peticiones y datos asíncronos.',
        },
        {
          name: 'hero-patterns',
          url: 'https://www.npmjs.com/package/hero-patterns',
          author: 'Alec Lomas',
          ...MIT,
          use: 'Hero Patterns desde TypeScript.',
        },
        {
          name: 'emoji-picker-element',
          url: 'https://github.com/nolanlawson/emoji-picker-element',
          author: 'Nolan Lawson',
          ...APACHE,
          use: 'Selector de emojis del chat.',
        },
        {
          name: 'ZXing para JavaScript (library)',
          url: 'https://github.com/zxing-js/library',
          author: 'ZXing y colaboradores',
          ...APACHE,
          use: 'Lectura del código de barras del ISBN.',
        },
        {
          name: 'ZXing para JavaScript (browser)',
          url: 'https://github.com/zxing-js/browser',
          author: 'ZXing y colaboradores',
          ...MIT,
          use: 'Acceso a la cámara para leer el ISBN.',
        },
        {
          name: 'Laravel Echo',
          url: 'https://github.com/laravel/echo',
          author: 'Taylor Otwell',
          ...MIT,
          use: 'Chat y notificaciones en directo.',
        },
        {
          name: 'pusher-js',
          url: 'https://github.com/pusher/pusher-js',
          author: 'Pusher',
          ...MIT,
          use: 'Conexión en directo que usa Laravel Echo.',
        },
      ],
    },
    {
      title: 'Librerías del servidor',
      credits: [
        {
          name: 'Laravel',
          url: 'https://laravel.com',
          author: 'Taylor Otwell',
          ...MIT,
          use: 'API, con Sanctum, Socialite y Reverb.',
        },
        {
          name: 'Scramble',
          url: 'https://scramble.dedoc.co',
          author: 'Dedoc',
          ...MIT,
          use: 'Documentación de la API.',
        },
        {
          name: 'Flysystem',
          url: 'https://flysystem.thephpleague.com',
          author: 'Frank de Jonge',
          ...MIT,
          use: 'Almacenamiento de las fotos.',
        },
      ],
    },
  ];
}

import { Routes } from '@angular/router';
import { adminGuard } from './core/admin.guard';
import { authGuard } from './core/auth.guard';
import { loginGuard } from './core/login.guard';
import { AdminLayout } from './pages/admin/layout/admin-layout/admin-layout';
import { AdminLibros } from './pages/admin/libros/admin-libros/admin-libros';
import { AdminUsuarios } from './pages/admin/usuarios/admin-usuarios/admin-usuarios';
import { AdminDenuncias } from './pages/admin/denuncias/admin-denuncias/admin-denuncias';
import { AuthCallback } from './pages/auth-callback/auth-callback';
import { CatalogoComponent } from './pages/catalogo/catalogo';
import { Mensajes } from './pages/chat/mensajes/mensajes';
import { IndexBeta } from './pages/index-beta/index-beta';
import { LibroDetalleComponent } from './pages/libro-detalle-component/libro-detalle-component';
import { LoginComponent } from './pages/login-component/login-component';
import { MisLibros } from './pages/mis-libros/mis-libros/mis-libros';
import { OfertasComponent } from './pages/ofertas-component/ofertas-component';
import { PerfilComponent } from './pages/perfil-component/perfil-component';
import { Privacy } from './pages/privacy/privacy';
import { SubirLibro } from './pages/subir-libro/subir-libro/subir-libro';
import { ValoracionesComponent } from './pages/valoraciones-component/valoraciones-component';

export const routes: Routes = [
  { path: '', title: 'LibroLibre: intercambia y regala libros', component: IndexBeta },
  {
    path: 'login',
    title: 'Entrar · LibroLibre',
    component: LoginComponent,
    canActivate: [loginGuard],
  },
  {
    path: 'privacidad',
    title: 'Privacidad · LibroLibre',
    component: Privacy,
    canActivate: [authGuard],
  },
  {
    path: 'creditos',
    title: 'Créditos y licencias · LibroLibre',
    loadComponent: () => import('./pages/credits/credits').then((m) => m.Credits),
  },
  { path: 'auth/callback', title: 'LibroLibre', component: AuthCallback },
  {
    path: 'admin',
    component: AdminLayout,
    canActivate: [authGuard, adminGuard],
    children: [
      { path: '', redirectTo: 'usuarios', pathMatch: 'full' },
      { path: 'usuarios', title: 'Usuarios (admin) · LibroLibre', component: AdminUsuarios },
      { path: 'libros', title: 'Libros (admin) · LibroLibre', component: AdminLibros },
      { path: 'denuncias', title: 'Denuncias (admin) · LibroLibre', component: AdminDenuncias },
    ],
  },
  {
    path: 'perfil',
    title: 'Tu perfil · LibroLibre',
    canActivate: [authGuard],
    component: PerfilComponent,
  },
  {
    path: 'subir-libro',
    title: 'Subir un libro · LibroLibre',
    component: SubirLibro,
    canActivate: [authGuard],
  },
  {
    path: 'perfil/catalogo',
    title: 'Tu catálogo · LibroLibre',
    component: MisLibros,
    canActivate: [authGuard],
  },
  {
    path: 'perfil/valoraciones',
    title: 'Tus valoraciones · LibroLibre',
    canActivate: [authGuard],
    component: ValoracionesComponent,
  },
  {
    path: 'perfil/ofertas',
    title: 'Ofertas · LibroLibre',
    canActivate: [authGuard],
    component: OfertasComponent,
  },
  {
    path: 'perfil/catalogo/:id/editar',
    title: 'Editar libro · LibroLibre',
    component: SubirLibro,
    canActivate: [authGuard],
  },
  {
    path: 'usuarios/:id',
    title: 'Perfil · LibroLibre',
    component: PerfilComponent,
  },
  {
    path: 'usuarios/:id/catalogo',
    title: 'Catálogo de usuario · LibroLibre',
    component: MisLibros,
  },
  {
    path: 'usuarios/:id/valoraciones',
    title: 'Valoraciones · LibroLibre',
    component: ValoracionesComponent,
  },
  { path: 'catalogo', title: 'Catálogo · LibroLibre', component: CatalogoComponent },
  { path: 'libros/:id', title: 'Libro · LibroLibre', component: LibroDetalleComponent },

  {
    path: 'mensajes',
    title: 'Mensajes · LibroLibre',
    loadComponent: () => import('./pages/chat/mensajes/mensajes').then((m) => m.Mensajes),
    canActivate: [authGuard],
  },
  {
    path: 'mensajes/:id',
    title: 'Mensajes · LibroLibre',
    loadComponent: () => import('./pages/chat/mensajes/mensajes').then((m) => m.Mensajes),
    canActivate: [authGuard],
  },
  // Chat básico (#70). Lazy: Echo y pusher-js solo se descargan al abrir un chat
  { path: 'solicitudes/:id/chat', redirectTo: 'mensajes/:id' },
  { path: '**', redirectTo: '' },
];

import { Routes } from '@angular/router';
import { adminGuard } from './core/admin.guard';
import { authGuard } from './core/auth.guard';
import { AdminLayout } from './pages/admin/layout/admin-layout/admin-layout';
import { AdminLibros } from './pages/admin/libros/admin-libros/admin-libros';
import { AdminUsuarios } from './pages/admin/usuarios/admin-usuarios/admin-usuarios';
import { AdminDenuncias } from './pages/admin/denuncias/admin-denuncias/admin-denuncias';
import { AuthCallback } from './pages/auth-callback/auth-callback';
import { CatalogoComponent } from './pages/catalogo/catalogo';
import { Mensajes } from './pages/chat/mensajes/mensajes';
import { HomeComponent } from './pages/home-component/home-component';
import { LibroDetalleComponent } from './pages/libro-detalle-component/libro-detalle-component';
import { LoginComponent } from './pages/login-component/login-component';
import { MisLibros } from './pages/mis-libros/mis-libros/mis-libros';
import { OfertasComponent } from './pages/ofertas-component/ofertas-component';
import { PerfilComponent } from './pages/perfil-component/perfil-component';
import { Privacy } from './pages/privacy/privacy';
import { SubirLibro } from './pages/subir-libro/subir-libro/subir-libro';
import { ValoracionesComponent } from './pages/valoraciones-component/valoraciones-component';

export const routes: Routes = [
  { path: '', component: HomeComponent },
  // Temporal: propuesta para la nueva portada
  {
    path: 'index-beta',
    loadComponent: () => import('./pages/index-beta/index-beta').then((m) => m.IndexBeta),
  },
  { path: 'login', component: LoginComponent },
  { path: 'privacidad', component: Privacy, canActivate: [authGuard] },
  {
    path: 'creditos',
    loadComponent: () => import('./pages/credits/credits').then((m) => m.Credits),
  },
  { path: 'auth/callback', component: AuthCallback },
  {
    path: 'admin',
    component: AdminLayout,
    canActivate: [authGuard, adminGuard],
    children: [
      { path: '', redirectTo: 'usuarios', pathMatch: 'full' },
      { path: 'usuarios', component: AdminUsuarios },
      { path: 'libros', component: AdminLibros },
      { path: 'denuncias', component: AdminDenuncias },
    ],
  },
  {
    path: 'perfil',
    canActivate: [authGuard],
    component: PerfilComponent,
  },
  { path: 'subir-libro', component: SubirLibro, canActivate: [authGuard] },
  { path: 'perfil/catalogo', component: MisLibros, canActivate: [authGuard] },
  {
    path: 'perfil/valoraciones',
    canActivate: [authGuard],
    component: ValoracionesComponent,
  },
  {
    path: 'perfil/ofertas',
    canActivate: [authGuard],
    component: OfertasComponent,
  },
  { path: 'perfil/catalogo/:id/editar', component: SubirLibro, canActivate: [authGuard] },
  {
    path: 'usuarios/:id',
    component: PerfilComponent,
  },
  {
    path: 'usuarios/:id/catalogo',
    component: MisLibros,
  },
  {
    path: 'usuarios/:id/valoraciones',
    component: ValoracionesComponent,
  },
  { path: 'catalogo', component: CatalogoComponent },
  { path: 'libros/:id', component: LibroDetalleComponent },

   {
    path: 'mensajes',
    loadComponent: () => import('./pages/chat/mensajes/mensajes').then((m) => m.Mensajes),
    canActivate: [authGuard],
  },
  {
    path: 'mensajes/:id',
    loadComponent: () => import('./pages/chat/mensajes/mensajes').then((m) => m.Mensajes),
    canActivate: [authGuard],
  },
  // Chat básico (#70). Lazy: Echo y pusher-js solo se descargan al abrir un chat
  {path: 'solicitudes/:id/chat', redirectTo: 'mensajes/:id' },
  { path: '**', redirectTo: '' },
];

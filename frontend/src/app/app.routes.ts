import { Routes } from '@angular/router';
import { adminGuard } from './core/admin.guard';
import { authGuard } from './core/auth.guard';
import { SubirLibro } from './pages/subir-libro/subir-libro/subir-libro';
import { MisLibros } from './pages/mis-libros/mis-libros/mis-libros';
import { AdminLayout } from './pages/admin/layout/admin-layout/admin-layout';
import { AdminLibros } from './pages/admin/libros/admin-libros/admin-libros';
import { AdminUsuarios } from './pages/admin/usuarios/admin-usuarios/admin-usuarios';
import { AuthCallback } from './pages/auth-callback/auth-callback';
import { CatalogoComponent } from './pages/catalogo/catalogo';
import { HomeComponent } from './pages/home-component/home-component';
import { LibroDetalleComponent } from './pages/libro-detalle-component/libro-detalle-component';
import { LoginComponent } from './pages/login-component/login-component';
import { PerfilComponent } from './pages/perfil-component/perfil-component';
import { Privacy } from './pages/privacy/privacy';

export const routes: Routes = [
  { path: '', component: HomeComponent },
  { path: 'login', component: LoginComponent },
  { path: 'privacidad', component: Privacy, canActivate: [authGuard] },
  { path: 'auth/callback', component: AuthCallback },
  {
    path: 'admin',
    component: AdminLayout,
    canActivate: [authGuard, adminGuard],
    children: [
      { path: '', redirectTo: 'usuarios', pathMatch: 'full' },
      { path: 'usuarios', component: AdminUsuarios },
      { path: 'libros', component: AdminLibros },
    ],
  },
  {
    path: 'perfil',
    canActivate: [authGuard],
    component: PerfilComponent,
  },
  { path: 'subir-libro', component: SubirLibro, canActivate: [authGuard] },
  { path: 'perfil/catalogo', component: MisLibros, canActivate: [authGuard] },
  { path: 'perfil/catalogo/:id/editar', component: SubirLibro, canActivate: [authGuard] },
  { path: 'catalogo', component: CatalogoComponent },
  { path: 'libros/:id', component: LibroDetalleComponent },
  { path: '**', redirectTo: '' },
];

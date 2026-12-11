import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { PerfilNav } from './perfil-nav';

describe('PerfilNav', () => {
  let component: PerfilNav;
  let fixture: ComponentFixture<PerfilNav>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [PerfilNav],
      providers: [provideRouter([])],
    }).compileComponents();

    fixture = TestBed.createComponent(PerfilNav);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});

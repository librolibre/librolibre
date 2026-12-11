import { provideHttpClient } from '@angular/common/http';
import { provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { MisLibros } from './mis-libros';

describe('MisLibros', () => {
  let component: MisLibros;
  let fixture: ComponentFixture<MisLibros>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [MisLibros],
      providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()],
    }).compileComponents();

    fixture = TestBed.createComponent(MisLibros);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});

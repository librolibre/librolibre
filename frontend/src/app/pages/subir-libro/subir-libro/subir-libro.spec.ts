import { provideHttpClient } from '@angular/common/http';
import { provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { SubirLibro } from './subir-libro';

describe('SubirLibro', () => {
  let component: SubirLibro;
  let fixture: ComponentFixture<SubirLibro>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [SubirLibro],
      providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()],
    }).compileComponents();

    fixture = TestBed.createComponent(SubirLibro);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});

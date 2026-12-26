import { provideHttpClient } from '@angular/common/http';
import { provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { Conversacion } from './conversacion';

describe('Conversacion', () => {
  let fixture: ComponentFixture<Conversacion>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [Conversacion],
      providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()],
    }).compileComponents();
    fixture = TestBed.createComponent(Conversacion);
    fixture.componentRef.setInput('offerId', 27);
    fixture.detectChanges();
  });

  it('should create', () => {
    expect(fixture.componentInstance).toBeTruthy();
  });
});

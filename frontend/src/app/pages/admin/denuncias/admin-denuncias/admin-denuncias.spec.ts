import { provideHttpClient } from '@angular/common/http';
import { provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { provideRouter } from '@angular/router';
import { AdminDenuncias } from './admin-denuncias';

describe('AdminDenuncias', () => {
  let component: AdminDenuncias;
  let fixture: ComponentFixture<AdminDenuncias>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [AdminDenuncias],
      providers: [provideRouter([]), provideHttpClient(), provideHttpClientTesting()],
    }).compileComponents();

    fixture = TestBed.createComponent(AdminDenuncias);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});
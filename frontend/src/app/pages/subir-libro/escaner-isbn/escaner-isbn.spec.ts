import { ComponentFixture, TestBed } from '@angular/core/testing';
import { EscanerIsbn } from './escaner-isbn';

describe('EscanerIsbn', () => {
  let component: EscanerIsbn;
  let fixture: ComponentFixture<EscanerIsbn>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [EscanerIsbn],
    }).compileComponents();

    fixture = TestBed.createComponent(EscanerIsbn);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});

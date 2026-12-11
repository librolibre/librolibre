import { ComponentFixture, TestBed } from '@angular/core/testing';
import { BuscadorIsbn } from './buscador-isbn';

describe('BuscadorIsbn', () => {
  let component: BuscadorIsbn;
  let fixture: ComponentFixture<BuscadorIsbn>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [BuscadorIsbn],
    }).compileComponents();

    fixture = TestBed.createComponent(BuscadorIsbn);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});

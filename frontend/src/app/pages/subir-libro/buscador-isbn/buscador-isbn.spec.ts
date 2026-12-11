import { provideHttpClient } from '@angular/common/http';
import { provideHttpClientTesting } from '@angular/common/http/testing';
import { ComponentFixture, TestBed } from '@angular/core/testing';
import { ControlContainer, FormControl, FormGroup, FormGroupDirective } from '@angular/forms';
import { BuscadorIsbn } from './buscador-isbn';


function formularioDePrueba(): FormGroupDirective {
  const directiva = new FormGroupDirective([], []);
  directiva.form = new FormGroup({ isbn: new FormControl('') });
  return directiva;
}

describe('BuscadorIsbn', () => {
  let component: BuscadorIsbn;
  let fixture: ComponentFixture<BuscadorIsbn>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [BuscadorIsbn],
      providers: [
        provideHttpClient(),
        provideHttpClientTesting(),
        { provide: ControlContainer, useValue: formularioDePrueba() },
      ],
    }).compileComponents();

    fixture = TestBed.createComponent(BuscadorIsbn);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});

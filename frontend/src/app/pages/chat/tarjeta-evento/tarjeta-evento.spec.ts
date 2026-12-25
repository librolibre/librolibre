import { ComponentFixture, TestBed } from '@angular/core/testing';
import { TarjetaEvento } from './tarjeta-evento';

describe('TarjetaEvento', () => {
  let component: TarjetaEvento;
  let fixture: ComponentFixture<TarjetaEvento>;

  beforeEach(async () => {
    await TestBed.configureTestingModule({
      imports: [TarjetaEvento],
    }).compileComponents();

    fixture = TestBed.createComponent(TarjetaEvento);
    component = fixture.componentInstance;
    await fixture.whenStable();
  });

  it('should create', () => {
    expect(component).toBeTruthy();
  });
});

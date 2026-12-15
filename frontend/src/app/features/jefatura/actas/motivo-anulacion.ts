import { DatePipe } from '@angular/common';
import { Component, inject } from '@angular/core';
import { MatButtonModule } from '@angular/material/button';
import { MAT_DIALOG_DATA, MatDialogModule } from '@angular/material/dialog';

import { Acta } from './actas-api';

// HU-23: muestra completo el motivo con que se anuló un acta
@Component({
  selector: 'app-motivo-anulacion',
  imports: [DatePipe, MatButtonModule, MatDialogModule],
  templateUrl: './motivo-anulacion.html',
  styleUrl: './motivo-anulacion.scss',
})
export class MotivoAnulacion {
  protected readonly acta = inject<Acta>(MAT_DIALOG_DATA);
}

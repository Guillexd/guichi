<?php

return [
    'required' => 'Completa el campo :attribute.',
    'present' => 'Falta el campo :attribute.',
    'email' => 'Escribe un correo electrónico válido.',
    'string' => 'El campo :attribute debe contener texto.',
    'integer' => 'El campo :attribute debe ser un número entero.',
    'date' => 'Indica una fecha válida para :attribute.',
    'date_format' => 'El campo :attribute debe tener el formato :format.',
    'after' => 'El campo :attribute debe ser posterior a :date.',
    'prohibited' => 'El campo :attribute no se admite en esta operación.',
    'in' => 'Selecciona un valor válido para :attribute.',
    'not_in' => 'El valor de :attribute no está permitido.',
    'array' => 'El campo :attribute debe ser una lista.',
    'distinct' => 'No se permiten valores repetidos en :attribute.',
    'exists' => 'El registro seleccionado ya no está disponible.',
    'unique' => 'Ya existe un registro con ese :attribute.',
    'between' => ['numeric' => 'El valor de :attribute debe estar entre :min y :max.'],
    'min' => ['numeric' => 'El valor de :attribute debe ser al menos :min.', 'string' => 'El campo :attribute requiere al menos :min caracteres.', 'array' => 'Selecciona al menos :min elementos.'],
    'max' => ['numeric' => 'El valor de :attribute no puede superar :max.', 'string' => 'El campo :attribute admite hasta :max caracteres.', 'array' => 'Selecciona hasta :max elementos.'],
    'attributes' => ['name' => 'nombre', 'email' => 'correo', 'password' => 'contraseña', 'amount' => 'importe', 'description' => 'concepto', 'frequency' => 'frecuencia', 'due_on' => 'vencimiento', 'ends_at' => 'fin', 'starts_at' => 'inicio', 'reason' => 'motivo', 'delta' => 'ajuste', 'role' => 'rol', 'minimum' => 'mínimo', 'price' => 'precio', 'note' => 'nota', 'category' => 'categoría'],
];

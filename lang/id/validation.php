<?php

return [
    'required' => 'Isian :attribute wajib diisi.',
    'string' => 'Isian :attribute harus berupa teks.',
    'integer' => 'Isian :attribute harus berupa bilangan bulat.',
    'numeric' => 'Isian :attribute harus berupa angka.',
    'array' => 'Isian :attribute harus berupa daftar.',
    'date' => 'Isian :attribute harus berupa tanggal yang valid.',
    'after_or_equal' => 'Isian :attribute harus setelah atau sama dengan :date.',
    'between' => [
        'numeric' => 'Isian :attribute harus antara :min dan :max.',
        'string' => 'Isian :attribute harus antara :min dan :max karakter.',
    ],
    'in' => 'Pilihan :attribute tidak valid.',
    'exists' => 'Pilihan :attribute tidak ditemukan.',
    'regex' => 'Format :attribute tidak valid.',
    'min' => [
        'numeric' => 'Isian :attribute minimal :min.',
        'string' => 'Isian :attribute minimal :min karakter.',
        'array' => 'Isian :attribute minimal berisi :min item.',
    ],
    'max' => [
        'numeric' => 'Isian :attribute maksimal :max.',
        'string' => 'Isian :attribute maksimal :max karakter.',
        'array' => 'Isian :attribute maksimal berisi :max item.',
    ],
    'size' => [
        'numeric' => 'Isian :attribute harus berukuran :size.',
        'string' => 'Isian :attribute harus berisi :size karakter.',
        'array' => 'Isian :attribute harus berisi :size item.',
    ],
    'attributes' => [
        'name' => 'nama',
        'organization' => 'organisasi',
        'venue' => 'tempat',
        'start_date' => 'tanggal mulai',
        'end_date' => 'tanggal selesai',
        'weights' => 'bobot',
        'reason' => 'alasan koreksi',
        'material_id' => 'materi',
        'rows' => 'data penilaian',
    ],
];

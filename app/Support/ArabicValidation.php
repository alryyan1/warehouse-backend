<?php

namespace App\Support;

class ArabicValidation
{
    /**
     * Generic Arabic messages keyed by rule name, used with the :attribute placeholder.
     */
    public static function messages(): array
    {
        return [
            'required' => ':attribute مطلوب',
            'string' => ':attribute يجب أن يكون نصًا',
            'numeric' => ':attribute يجب أن يكون رقمًا',
            'integer' => ':attribute يجب أن يكون رقمًا صحيحًا',
            'boolean' => ':attribute غير صالح',
            'email' => ':attribute بريد إلكتروني غير صالح',
            'min' => ':attribute قليل جدًا',
            'max' => ':attribute كبير جدًا',
            'unique' => ':attribute مستخدم من قبل',
            'exists' => ':attribute المحدد غير موجود',
            'different' => ':attribute يجب أن يكون مختلفًا عن المخزن الآخر',
            'in' => ':attribute غير صالح',
            'distinct' => ':attribute مكرر',
            'not_regex' => ':attribute يحتوي على أحرف غير مسموحة',
            'array' => ':attribute يجب أن يكون قائمة',
            'present' => ':attribute مطلوب',
            'date' => ':attribute تاريخ غير صالح',
            'after_or_equal' => ':attribute لا يمكن أن يسبق :date',
            'prohibited' => ':attribute لا يمكن تغييره',
        ];
    }
}

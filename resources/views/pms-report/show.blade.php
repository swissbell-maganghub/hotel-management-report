@extends('layouts.base')

@section('title', $upload->report_type->label($locale).' '.$slot)

@section('body')
<style>@media print { @page { size: A4 landscape; margin: 10mm; } body { background: #fff; } }</style>

@include('pms-report.report', ['embedded' => false])
@endsection

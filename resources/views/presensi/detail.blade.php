@extends('layouts.app')

@section('title', 'Detail Presensi')
@section('page-title', 'Detail Presensi')

@section('content')
<div class="card border-0 shadow-sm p-4">
    <h5 class="fw-bold mb-3">Detail Data Presensi</h5>
    <table class="table table-bordered">
        <tr><th style="width: 200px;">NIM</th><td>{{ $presensi['nim'] }}</td></tr>
        <tr><th>Nama</th><td>{{ $presensi['nama'] }}</td></tr>
        <tr><th>Mata Kuliah</th><td>{{ $presensi['matkul'] }}</td></tr>
        <tr><th>Tanggal</th><td>{{ $presensi['tanggal'] }}</td></tr>
        <tr><th>Waktu</th><td>{{ $presensi['waktu'] }}</td></tr>
        <tr><th>Metode</th><td>{{ $presensi['metode'] }}</td></tr>
        <tr><th>Status</th><td>{{ $presensi['status'] }}</td></tr>
        <tr><th>Alasan / Catatan</th><td>{{ $presensi['alasan'] }}</td></tr>
    </table>
    <div>
        <a href="{{ route('presensi.index') }}" class="btn btn-secondary">Kembali</a>
    </div>
</div>
@endsection
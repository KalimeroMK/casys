@extends('layouts.app')

@section('content')
    <section class="page-section">
        <div class="container-fluid">
            <div class="row justify-content-center">
                <div class="col-md-5">
                    <div class="card">
                        <div class="card-header">Payment system</div>
                        <div class="card-body">
                            <form
                                    action="{{ $casys['url'] }}"
                                    method="POST"
                                    id="cPayForm"
                                    name="cPayForm"
                            >
                                @foreach ($casys['required'] as $key => $value)
                                    <input id="{{ $key }}" name="{{ $key }}" value="{{ $value }}" type="hidden"/>
                                @endforeach
                                <input id="CheckSumHeader" name="CheckSumHeader" value="{{ $casys['checkSumHeader'] }}"
                                       type="hidden"/>
                                <input id="CheckSum" name="CheckSum" value="{{ $casys['checkSum'] }}" type="hidden"/>
                                @foreach ($casys['user'] as $key => $value)
                                    <input id="{{ $key }}" name="{{ $key }}" value="{{ $value }}" type="hidden"/>
                                @endforeach
                                @foreach ($casys['extra'] ?? [] as $key => $value)
                                    <input id="{{ $key }}" name="{{ $key }}" value="{{ $value }}" type="hidden"/>
                                @endforeach
                                <p class="text-center my-4">Redirecting to cPay...</p>
                                <noscript>
                                    <div class="text-center mb-4"><input type="submit" value="Pay"/></div>
                                </noscript>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
@endsection
@push('scripts')
    <script>
        window.addEventListener('DOMContentLoaded', () => {
            document.getElementById('cPayForm').submit();
        })
    </script>
@endpush

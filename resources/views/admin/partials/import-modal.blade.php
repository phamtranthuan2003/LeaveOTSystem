@if (session('import_errors'))
    <div data-auto-modal="{{ $modalId }}" hidden></div>
@endif

<div class="modal" id="{{ $modalId }}">
    <div class="modal-card">
        <form method="POST" action="{{ $action }}" enctype="multipart/form-data">
            @csrf
            @foreach ($hidden ?? [] as $name => $value)
                <input type="hidden" name="{{ $name }}" value="{{ $value }}">
            @endforeach
            <div class="modal-head">
                <div>
                    <h3>{{ $title }}</h3>
                    <p>{{ $subtitle }}</p>
                </div>
                <button type="button" class="modal-close" data-modal-close>
                    <svg class="icon"><use href="#i-x"></use></svg>
                </button>
            </div>
            <div class="modal-body">
                @if (session('import_errors'))
                    <div class="alert alert-error" style="margin-bottom: 14px">
                        <svg class="icon"><use href="#i-alert"></use></svg>
                        <div>
                            <strong>Các dòng chưa import được:</strong>
                            <ul style="margin: 6px 0 0 18px; max-height: 180px; overflow-y: auto">
                                @foreach (session('import_errors') as $importError)
                                    <li>{{ $importError }}</li>
                                @endforeach
                            </ul>
                        </div>
                    </div>
                @endif

                <div class="field">
                    <label for="{{ $modalId }}-file">Tệp Excel hoặc CSV <span class="req">*</span></label>
                    <input id="{{ $modalId }}-file" name="file" type="file" class="input" accept=".xlsx,.xls,.csv,.txt" required>
                    @error('file')<span class="error-text">{{ $message }}</span>@enderror
                    @if (! empty($templateUrl))
                        <a href="{{ $templateUrl }}" class="btn btn-ghost btn-sm mt-8" style="align-self: flex-start">
                            <svg class="icon"><use href="#i-download"></use></svg>
                            Tải file mẫu Excel
                        </a>
                    @endif
                </div>

                <div class="note-box mt-12">{!! $hint !!}</div>
            </div>
            <div class="modal-foot">
                <button type="button" class="btn btn-outline" data-modal-close>Đóng</button>
                <button type="submit" class="btn btn-primary">
                    <svg class="icon"><use href="#i-check"></use></svg>
                    Import
                </button>
            </div>
        </form>
    </div>
</div>

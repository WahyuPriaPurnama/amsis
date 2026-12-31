{{-- Wrapper Background: Mengisi penuh sisa area antara Header dan Footer tanpa gap --}}
<div id="vanta-login-wrapper"
    class="flex-grow-1 w-100 position-relative d-flex align-items-center py-4 py-md-0 overflow-hidden"
    style="background-color: #7e7e7e;">

    {{-- Layer Vanta.js WAVES (hanya di halaman login) --}}
    <div id="vanta-login-bg"
        class="position-absolute top-0 start-0 w-100 h-100"
        style="z-index: 0; pointer-events: none;"
        aria-hidden="true"></div>

    {{-- Overlay Gradasi agar form tetap terbaca di atas waves abu-abu --}}
    <div class="position-absolute top-0 start-0 w-100 h-100"
        style="z-index: 1; pointer-events: none; background: linear-gradient(90deg, rgba(15,23,42,0.18) 0%, rgba(15,23,42,0.52) 100%);"></div>

    {{-- Container Form --}}
    <div class="container position-relative" style="z-index: 2;">
        <div class="row justify-content-center justify-content-md-end">
            <div class="col-12 col-sm-8 col-md-6 col-lg-4 me-md-4">
                @component('components.card')
                @slot('header')
                <div class="text-center fw-bold">Selamat Datang di AMS Information System</div>
                @endslot

                <form wire:submit.prevent="authenticate">
                    {{-- Input Username --}}
                    <div class="mb-3">
                        <label for="email" class="form-label">Username</label>
                        <input type="text"
                            id="email"
                            wire:model.blur="email"
                            class="form-control @error('email') is-invalid @enderror"
                            placeholder="Masukkan username"
                            autofocus>
                        @error('email')
                        <span class="invalid-feedback d-block"><strong>{{ $message }}</strong></span>
                        @enderror
                    </div>

                    {{-- Input Password dengan Toggle Alpine.js --}}
                    <div class="mb-3" x-data="{ showPassword: false }">
                        <label for="password" class="form-label">Password</label>
                        <div class="input-group">
                            <input :type="showPassword ? 'text' : 'password'"
                                id="password"
                                wire:model.blur="password"
                                class="form-control @error('password') is-invalid @enderror"
                                placeholder="••••••••">
                            <button type="button"
                                class="btn btn-outline-secondary"
                                @click="showPassword = !showPassword"
                                tabindex="-1">
                                <i class="fas" :class="showPassword ? 'fa-eye-slash' : 'fa-eye'"></i>
                            </button>
                        </div>
                        @error('password')
                        <span class="invalid-feedback d-block"><strong>{{ $message }}</strong></span>
                        @enderror
                    </div>

                    {{-- Action Button --}}
                    <div class="d-grid gap-2 mt-4">
                        <button type="submit"
                            class="btn btn-success"
                            wire:loading.attr="disabled">
                            <span wire:loading.remove>
                                <i class="fas fa-sign-in-alt me-1"></i> Login
                            </span>
                            <span wire:loading>
                                <span class="spinner-border spinner-border-sm me-1" role="status"></span> Memproses...
                            </span>
                        </button>
                    </div>
                </form>
                @endcomponent
            </div>
        </div>
    </div>
</div>

@once
    @push('scripts')
    <script src="https://cdnjs.cloudflare.com/ajax/libs/three.js/r134/three.min.js"></script>
    <script src="https://cdn.jsdelivr.net/npm/vanta@latest/dist/vanta.waves.min.js"></script>
    <script>
        (function () {
            let loginVantaEffect = null;

            function initLoginVanta() {
                const target = document.getElementById('vanta-login-bg');
                if (!target) {
                    destroyLoginVanta();
                    return;
                }

                if (!window.VANTA || !window.VANTA.WAVES) return;
                if (window.innerWidth < 576) return;

                destroyLoginVanta();

                loginVantaEffect = window.VANTA.WAVES({
                    el: '#vanta-login-bg',
                    mouseControls: true,
                    touchControls: true,
                    gyroControls: false,
                    minHeight: 200.00,
                    minWidth: 200.00,
                    scale: 1.00,
                    scaleMobile: 1.00,
                    color: 0x7e7e7e,
                    shininess: 30,
                    waveHeight: 15,
                    waveSpeed: 1,
                    zoom: 1
                });
            }

            function destroyLoginVanta() {
                if (loginVantaEffect) {
                    loginVantaEffect.destroy();
                    loginVantaEffect = null;
                }
            }

            document.addEventListener('DOMContentLoaded', initLoginVanta);
            document.addEventListener('livewire:navigated', initLoginVanta);
            document.addEventListener('livewire:navigating', destroyLoginVanta);
        })();
    </script>
    @endpush
@endonce
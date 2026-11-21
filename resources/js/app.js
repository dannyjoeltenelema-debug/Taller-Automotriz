/*
 | Componentes Alpine del panel. Viven aquí (archivo cacheado por el navegador) y no en el HTML
 | de cada página: así el layout pesa menos en cada navegación.
 | Alpine lo trae Livewire; se registran en "alpine:init".
 */
document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine

    // Menú persistente (@persist): marca el ítem activo según la URL (como wire:current: /panel/ordenes
    // cubre /panel/ordenes/nueva) y desliza el indicador con transform (la altura no se anima).
    Alpine.data('indicadorNav', () => ({
        y: 0,
        h: 0,
        visible: false,
        mover() {
            const actual = window.location.pathname.replace(/\/+$/, '').split('/')
            const coincide = (path) => path.replace(/\/+$/, '').split('/').every((seg, i) => seg === actual[i])
            this.$el.querySelectorAll('a.nav-link[href]').forEach((a) => {
                // data-activo-tambien: otra sección que cuenta como este ítem (p. ej. la pestaña "Archivos de log").
                const tambien = a.dataset.activoTambien
                a.classList.toggle('active', coincide(new URL(a.href).pathname) || (tambien ? coincide(tambien) : false))
            })
            const activo = this.$el.querySelector('.nav-link.active')
            if (! activo) { this.visible = false; return }
            this.y = activo.offsetTop
            this.h = activo.offsetHeight
            this.visible = true
        },
        get estilo() {
            return `transform: translateY(${this.y}px); height: ${this.h}px; opacity: ${this.visible ? 1 : 0}`
        },
    }))

    // Toasts arriba a la derecha que se van solos.
    Alpine.data('toasts', (iniciales = []) => ({
        lista: [],
        n: 0,
        init() {
            iniciales.forEach(([tipo, mensaje]) => this.agregar(mensaje, tipo))
        },
        agregar(mensaje, tipo = 'ok', enlace = null) {
            const id = ++this.n
            this.lista.push({ id, mensaje, tipo, enlace, visible: true })
            // Los errores duran más: pueden traer un código ERR-XXXXXX que el usuario quiere anotar.
            setTimeout(() => this.cerrar(id), tipo === 'error' ? 10000 : 3500)
        },
        cerrar(id) {
            const t = this.lista.find((x) => x.id === id)
            if (! t) return
            t.visible = false
            setTimeout(() => { this.lista = this.lista.filter((x) => x.id !== id) }, 200)
        },
    }))

    // Cerrar sesión sin <form> clásico: POST al action Logout y navegación de Livewire al portal.
    Alpine.data('cerrarSesion', (urlLogout, urlDestino) => ({
        cerrando: false,
        async salir() {
            if (this.cerrando) return
            this.cerrando = true
            const token = document.querySelector('meta[name="csrf-token"]')?.content ?? ''
            try {
                await fetch(urlLogout, {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': token, 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin',
                })
            } finally {
                window.Livewire.navigate(urlDestino)
            }
        },
    }))
})

// Fila recién creada: resaltado tenue del acento que se apaga en ~1 s (clase .fila-nueva en movimiento.css).
// Livewire: $this->dispatch('fila-nueva', id: 'cli-15') y la fila lleva data-fila="cli-15".
window.addEventListener('fila-nueva', (e) => {
    const id = e.detail?.id
    if (! id) return
    requestAnimationFrame(() => requestAnimationFrame(() => {
        const fila = document.querySelector(`[data-fila="${CSS.escape(id)}"]`)
        if (! fila) return
        fila.classList.remove('fila-nueva')
        void fila.offsetWidth // reinicia la animación si ya estaba
        fila.classList.add('fila-nueva')
        setTimeout(() => fila.classList.remove('fila-nueva'), 1300)
    }))
})

// Fallos de las acciones de Livewire: en lugar del modal por defecto ("404 Not Found" en blanco), un toast
// discreto con el código de referencia ERR-XXXXXX (cabecera X-Codigo-Error que pone App\Support\RegistroErrores).
// 419 = sesión expirada: el toast lleva el enlace para volver a entrar. API de Livewire 4: Livewire.interceptRequest.
function avisarError(mensaje, enlace = null) {
    window.dispatchEvent(new CustomEvent('toast', { detail: { mensaje, tipo: 'error', enlace } }))
}

function textosErrores() {
    try {
        return JSON.parse(document.querySelector('[data-toasts]')?.dataset.textos ?? '{}')
    } catch {
        return {}
    }
}

function registrarErroresLivewire() {
    const Livewire = window.Livewire
    if (! Livewire?.interceptRequest || window.__erroresLivewire) return
    window.__erroresLivewire = true

    Livewire.interceptRequest(({ onError, onFailure }) => {
        onError(({ response, preventDefault }) => {
            // Solo en local y si se activó en config/taller.php (errores.modal_livewire_en_local): modal de detalle.
            if (document.querySelector('[data-toasts]')?.dataset.modalLivewire === '1') return
            preventDefault()

            const t = textosErrores()
            if (response.status === 419) {
                avisarError(t.sesion_expirada, { texto: t.iniciar_sesion, url: t.url_login })
                return
            }
            const codigo = response.headers.get('X-Codigo-Error')
            const base = response.status === 403 ? t.sin_permiso : t.accion_fallida
            avisarError(codigo ? `${base} ${(t.codigo ?? '').replace(':codigo', codigo)}` : base)
        })
        onFailure(() => avisarError(textosErrores().sin_conexion))
    })
}

if (window.Livewire) registrarErroresLivewire()
document.addEventListener('livewire:init', registrarErroresLivewire)

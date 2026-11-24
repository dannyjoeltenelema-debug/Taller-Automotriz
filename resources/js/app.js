/*
 | Componentes Alpine del panel. Viven aquí (archivo cacheado por el navegador) y no en el HTML
 | de cada página: así el layout pesa menos en cada navegación.
 | Alpine lo trae Livewire; se registran en "alpine:init".
 */
/*
 | Dinero en el navegador: SOLO para mostrar. Centavos enteros (nunca float) con el mismo redondeo half-up de
 | App\Support\Dinero; el servidor recalcula todo con BCMath al guardar y es la fuente de verdad.
 */
const Dinero = {
    // "12.345" → 1235 (redondea a 2 decimales); texto inválido → 0. Admite coma decimal.
    centavos(v) {
        let s = String(v ?? '').trim().replace(',', '.')
        if (! /^-?(\d+\.?\d*|\.\d+)$/.test(s)) return 0
        const neg = s.startsWith('-')
        if (neg) s = s.slice(1)
        const [ent, dec = ''] = s.split('.')
        const milesimas = parseInt(ent || '0', 10) * 1000 + parseInt((dec + '000').slice(0, 3), 10)
        const c = Math.floor((milesimas + 5) / 10)
        return neg ? -c : c
    },
    // round(a × b, 2) con a y b en centavos.
    multiplicar(aC, bC) {
        const p = aC * bC
        return Math.sign(p) * Math.floor((Math.abs(p) + 50) / 100)
    },
    // round(base × % / 100, 2) con base y % en centavos.
    porcentaje(baseC, pctC) {
        const p = baseC * pctC
        return Math.sign(p) * Math.floor((Math.abs(p) + 5000) / 10000)
    },
    // Mismo formato que Dinero::mostrar(): "$ 1,234.50".
    mostrar(c) {
        const abs = Math.abs(c)
        const ent = Math.floor(abs / 100).toString().replace(/\B(?=(\d{3})+(?!\d))/g, ',')
        return '$ ' + (c < 0 ? '-' : '') + ent + '.' + String(abs % 100).padStart(2, '0')
    },
    texto(c) {
        const abs = Math.abs(c)
        return (c < 0 ? '-' : '') + Math.floor(abs / 100) + '.' + String(abs % 100).padStart(2, '0')
    },
}

/*
 | Totales de la OT a partir del estado de Livewire ($wire.items + $wire.presupuesto), en centavos.
 | Mismo orden que CalculadorDescuento: subtotal = Σ round(cant × precio) → descuento → base → IVA → total.
 */
function totalesOt($wire) {
    const lineas = ($wire.items ?? []).map((it) => Dinero.multiplicar(Dinero.centavos(it.cantidad), Dinero.centavos(it.precio_unitario)))
    const p = $wire.presupuesto ?? {}
    const subtotal = lineas.reduce((a, b) => a + b, 0) + Dinero.centavos(p.productos)
    const descuento = Dinero.porcentaje(subtotal, Dinero.centavos(p.descuento))
    const base = subtotal - descuento
    const conIva = $wire.incluye_iva !== false // interruptor "Incluir IVA" (sin IVA → 0)
    const iva = conIva ? Dinero.porcentaje(base, Dinero.centavos(p.iva)) : 0
    return { lineas, subtotal, descuento, iva, total: base + iva, conIva }
}

// Qué falta para guardar la OT (mismo criterio que las reglas obligatorias del servidor). Solo para guiar.
function faltantesOt($wire, requiereAsesor) {
    const km = String($wire.kilometraje_ingreso ?? '').trim()
    return [
        ! $wire.cliente_id && 'cliente',
        $wire.cliente_id && ! $wire.vehiculo_id && 'vehiculo',
        (km === '' || ! /^\d+$/.test(km)) && 'kilometraje',
        requiereAsesor && ! $wire.asesor_id && 'asesor',
        $wire.estado_cobro === 'pagado' && ! $wire.forma_cobro && 'forma_cobro',
    ].filter(Boolean)
}

// Primer mensaje de error visible del formulario: hace scroll suave hasta él (tras un Guardar con errores).
function irAlPrimerError(raiz) {
    const err = Array.from(raiz.querySelectorAll('.err')).find((e) => e.offsetParent !== null && e.textContent.trim() !== '')
    const destino = err?.parentElement ?? err // el contenedor del campo (label + input + error)
    destino?.scrollIntoView({ behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'center' })
    destino?.querySelector('input, select, textarea')?.focus({ preventScroll: true })
}

window.TallerOt = { Dinero, totalesOt, faltantesOt }

/*
 | Modales abiertos (pila) y bloqueo del scroll de fondo: mientras haya uno, <html> queda con overflow oculto y
 | --ancho-scroll compensa la barra que desaparece para que la página no salte (ver .modal-abierto en panel.css).
 */
const modalesAbiertos = {
    pila: [],
    poner(m) {
        if (this.pila.includes(m)) return
        if (this.pila.length === 0) {
            const raiz = document.documentElement
            raiz.style.setProperty('--ancho-scroll', `${window.innerWidth - raiz.clientWidth}px`)
            raiz.classList.add('modal-abierto')
        }
        this.pila.push(m)
    },
    sacar(m) {
        this.pila = this.pila.filter((x) => x !== m)
        if (this.pila.length === 0) {
            document.documentElement.classList.remove('modal-abierto')
            document.documentElement.style.removeProperty('--ancho-scroll')
        }
    },
    esElDeArriba(m) {
        return this.pila[this.pila.length - 1] === m
    },
}

const ENFOCABLES = 'a[href], button:not([disabled]), input:not([disabled]):not([type="hidden"]), select:not([disabled]), textarea:not([disabled]), iframe, [tabindex]:not([tabindex="-1"])'
const visibles = (raiz, selector) => Array.from(raiz?.querySelectorAll(selector) ?? []).filter((e) => e.offsetParent !== null && e.tabIndex !== -1)
let serieModal = 0

document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine

    // Modal del panel (<x-modal>): abierto = propiedad de Livewire (bool o id) o estado propio abierto por un evento.
    Alpine.data('modal', ({ modelo = null, evento = null, accionCerrar = null, fuera = false }) => ({
        clave: ++serieModal,
        abiertoLocal: false,
        datos: {},
        focoPrevio: null,
        escucha: null,
        init() {
            if (evento) {
                this.escucha = (e) => { this.datos = e.detail ?? {}; this.abiertoLocal = true }
                window.addEventListener(evento, this.escucha)
            }
            this.$watch('abierto', (v) => (v ? this.alAbrir() : this.alCerrar()))
            if (this.abierto) this.alAbrir()
        },
        destroy() {
            if (this.escucha) window.removeEventListener(evento, this.escucha)
            modalesAbiertos.sacar(this.clave)
        },
        get abierto() {
            return modelo ? !! this.$wire[modelo] : this.abiertoLocal
        },
        alAbrir() {
            modalesAbiertos.poner(this.clave)
            this.focoPrevio = document.activeElement
            this.$nextTick(() => requestAnimationFrame(() => this.enfocar()))
        },
        alCerrar() {
            modalesAbiertos.sacar(this.clave)
            if (this.focoPrevio?.isConnected) this.focoPrevio.focus({ preventScroll: true })
            this.focoPrevio = null
        },
        enfocar() {
            if (! this.abierto) return
            const cuerpo = this.$refs.cuerpo
            if (cuerpo) cuerpo.scrollTop = 0
            const campo = visibles(cuerpo, '[data-foco]')[0]
                ?? visibles(cuerpo, 'input:not([disabled]):not([readonly]):not([type="file"]), select:not([disabled]), textarea:not([disabled])')[0]
            const destino = campo ?? this.$refs.caja
            destino?.focus({ preventScroll: true })
        },
        cerrar() {
            if (! modelo) { this.abiertoLocal = false; return }
            if (accionCerrar) { this.$wire.call(accionCerrar); return }
            // Diferido: viaja con la siguiente petición; cerrar no va al servidor.
            this.$wire.$set(modelo, typeof this.$wire[modelo] === 'boolean' ? false : null, false)
        },
        alEscape(e) {
            if (! this.abierto || e.defaultPrevented || ! modalesAbiertos.esElDeArriba(this.clave)) return
            e.preventDefault() // un Esc cierra un solo modal
            this.cerrar()
        },
        alFondo() {
            if (fuera) this.cerrar()
        },
        // El foco no sale del modal con Tab / Shift+Tab.
        atraparFoco(e) {
            if (e.defaultPrevented) return
            const lista = visibles(this.$refs.caja, ENFOCABLES)
            if (! lista.length) { e.preventDefault(); return }
            const [primero, ultimo] = [lista[0], lista[lista.length - 1]]
            const activo = document.activeElement
            if (e.shiftKey && (activo === primero || activo === this.$refs.caja)) { e.preventDefault(); ultimo.focus() }
            if (! e.shiftKey && activo === ultimo) { e.preventDefault(); primero.focus() }
        },
    }))

    // Presupuesto de la OT (chips + tabla de líneas): 0 peticiones por clic. Las líneas son $wire.items
    // (estado local de Livewire, diferido): se envían con la siguiente acción (Guardar).
    Alpine.data('presupuestoOt', ({ servicios, filtroDesde, componente }) => ({
        servicios,
        componente,
        filtro: '',
        errores: {},
        init() {
            // Los errores de validación de cada fila (items.N.campo): esta zona tiene wire:ignore, así que se
            // copian del snapshot cada vez que Livewire responde.
            const leer = () => { this.errores = { ...(this.$wire.$errors.messages() ?? {}) } }
            leer()
            this.$wire.$interceptMessage(({ onSuccess }) => onSuccess(({ onMorphed }) => onMorphed(leer)))
        },
        get items() {
            return this.$wire.items
        },
        get totales() {
            return totalesOt(this.$wire)
        },
        get conFiltro() {
            return this.servicios.length > filtroDesde
        },
        visible(s) {
            const f = this.filtro.trim().toLowerCase()
            return f === '' || s.nombre.toLowerCase().includes(f)
        },
        get sinCoincidencias() {
            return this.servicios.every((s) => ! this.visible(s))
        },
        indiceDe(servicioId) {
            return this.items.findIndex((it) => it.tipo === 'servicio_fijo' && Number(it.servicio_id) === Number(servicioId))
        },
        agregado(s) {
            return this.indiceDe(s.id) !== -1
        },
        agregar(s) {
            let i = this.indiceDe(s.id)
            if (i === -1) {
                this.items.push({ tipo: 'servicio_fijo', servicio_id: s.id, descripcion: s.nombre, cantidad: '1', precio_unitario: s.precio })
                i = this.items.length - 1
            } else {
                // Ya estaba: suma 1 (no duplica la línea).
                const c = Dinero.centavos(this.items[i].cantidad) + 100
                this.items[i].cantidad = Dinero.texto(c).replace(/\.00$/, '')
            }
            this.destello(i)
        },
        agregarLibre() {
            this.items.push({ tipo: 'libre', servicio_id: null, descripcion: '', cantidad: '1', precio_unitario: '0.00' })
            const i = this.items.length - 1
            this.$nextTick(() => this.$root.querySelector(`[data-fila="${componente}-item-${i}"] input`)?.focus())
        },
        quitar(i) {
            this.items.splice(i, 1)
            // Los errores son por posición: tras quitar una fila ya no corresponden.
            this.errores = {}
        },
        destello(i) {
            window.dispatchEvent(new CustomEvent('fila-nueva', { detail: { id: `${componente}-item-${i}` } }))
        },
        error(i, campo) {
            return (this.errores[`items.${i}.${campo}`] ?? [])[0] ?? ''
        },
        subtotal(i) {
            return Dinero.mostrar(this.totales.lineas[i] ?? 0)
        },
        mostrar(c) {
            return Dinero.mostrar(c)
        },
        precio(s) {
            return Dinero.mostrar(Dinero.centavos(s.precio))
        },
    }))

    // Progreso de la OT por pasos (columna derecha). Estado de cada paso: pendiente / completo / error; clic → scroll
    // suave a su sección. Lee $wire (reactivo): se actualiza con cada cambio, también los locales de Alpine.
    // Tras un Guardar con errores marca los pasos con error y lleva al primer campo con error.
    Alpine.data('progresoOt', ({ requiereAsesor, tecnicos, estados, estadosCobro, formas, textos }) => ({
        errores: {},
        init() {
            const leer = () => { this.errores = { ...(this.$wire.$errors.messages() ?? {}) } }
            leer()
            this.$wire.$interceptMessage(({ onSuccess }) => onSuccess(({ onMorphed }) => onMorphed(leer)))
            this.$wire.$interceptMessage('guardar', ({ onSuccess }) => onSuccess(({ onMorphed }) => onMorphed(() => {
                if (Object.keys(this.$wire.$errors.messages() ?? {}).length) {
                    requestAnimationFrame(() => irAlPrimerError(this.$root.closest('[wire\\:id]') ?? document))
                }
            })))
        },
        // Qué campos (claves de error del servidor) pertenecen a cada paso.
        claves: {
            cliente: ['cliente_id', 'vehiculo_id', 'sede_id', 'fecha_ingreso'],
            recepcion: ['kilometraje_ingreso', 'proximo_kilometraje', 'nivel_combustible', 'observaciones_recepcion', 'checklist'],
            diagnostico: ['diagnostico', 'items'],
            tecnico: ['tecnico_id', 'asesor_id', 'estado'],
            cobro: ['estado_cobro', 'forma_cobro', 'incluye_iva'],
        },
        tieneError(paso) {
            return Object.keys(this.errores).some((k) => this.claves[paso].some((c) => k === c || k.startsWith(c + '.')))
        },
        get pasos() {
            const w = this.$wire
            const g = w.guia ?? {}
            const km = String(w.kilometraje_ingreso ?? '').trim()
            const lista = w.checklist ?? []
            const n = (w.items ?? []).length
            const falta = faltantesOt(w, requiereAsesor)
            return [
                { id: 'cliente', seccion: 'ot-seccion-cliente', completo: !! (w.cliente_id && w.vehiculo_id),
                    detalle: g.placa ? `${g.placa} · ${g.cliente ?? ''}` : (g.cliente ?? textos.sin_vehiculo) },
                { id: 'recepcion', seccion: 'ot-seccion-recepcion', completo: ! falta.includes('kilometraje'),
                    detalle: (km !== '' ? `${Number(km).toLocaleString('es-EC')} km · ` : textos.sin_km + ' · ')
                        + textos.revisados.replace(':n', lista.filter((c) => c.ok).length).replace(':total', lista.length) },
                { id: 'diagnostico', seccion: 'ot-seccion-diagnostico', completo: n > 0,
                    detalle: n === 0 ? textos.lineas[0] : (n === 1 ? textos.lineas[1] : textos.lineas[2].replace(':n', n)) },
                { id: 'tecnico', seccion: 'ot-seccion-tecnico', completo: ! falta.includes('asesor') && !! w.estado,
                    detalle: (tecnicos[w.tecnico_id] ?? textos.sin_tecnico) + ' · ' + (estados[w.estado] ?? '') },
                { id: 'cobro', seccion: 'ot-seccion-cobro', completo: ! falta.includes('forma_cobro'),
                    detalle: (estadosCobro[w.estado_cobro] ?? '') + (w.forma_cobro ? ' · ' + (formas[w.forma_cobro] ?? w.forma_cobro)
                        : (w.estado_cobro === 'pagado' ? ' · ' + textos.sin_forma : '')) },
            ].map((p) => ({ ...p, estado: this.tieneError(p.id) ? 'error' : (p.completo ? 'completo' : 'pendiente') }))
        },
        ir(seccion) {
            document.getElementById(seccion)?.scrollIntoView({
                behavior: window.matchMedia('(prefers-reduced-motion: reduce)').matches ? 'auto' : 'smooth', block: 'start',
            })
        },
    }))

    // Resumen de totales en vivo (columna derecha). Solo muestra; el servidor recalcula al guardar.
    Alpine.data('resumenOt', ({ requiereAsesor = false, nombresFaltantes = {} } = {}) => ({
        get t() {
            return totalesOt(this.$wire)
        },
        get p() {
            return this.$wire.presupuesto ?? {}
        },
        get faltan() {
            return faltantesOt(this.$wire, requiereAsesor).map((f) => nombresFaltantes[f] ?? f).join(', ')
        },
        mostrar(c) {
            return Dinero.mostrar(c)
        },
        porcentaje(v) {
            const s = String(v ?? '0')
            return s.includes('.') ? s.replace(/0+$/, '').replace(/\.$/, '') : s
        },
        guardar() {
            this.$wire.guardar(Dinero.texto(this.t.total))
        },
    }))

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

    // Recepción de la OT: checklist + Observaciones, 100 % en el navegador (0 peticiones por clic).
    // items y obs vienen de $wire.entangle (diferido): Livewire los envía con la siguiente acción (Guardar).
    // Marcar un ítem agrega "- Nombre" en línea propia a Observaciones; desmarcarlo quita SOLO esa línea y solo
    // si sigue igual a como se agregó. Nunca toca lo que el usuario escribió.
    Alpine.data('checklistRecepcion', ({ items, obs, manualesMax, nombreMax, textos }) => ({
        items,
        obs,
        agregando: false,
        nuevo: '',
        error: '',
        linea(it) {
            return '- ' + it.nombre
        },
        lineas() {
            return (this.obs ?? '').split('\n')
        },
        anotar(texto) {
            if (this.lineas().some((l) => l.trimEnd() === texto)) return // sin duplicados
            const o = this.obs ?? ''
            this.obs = o === '' ? texto : (o.endsWith('\n') ? o + texto : o + '\n' + texto)
        },
        desanotar(texto) {
            const ls = this.lineas()
            const i = ls.findIndex((l) => l.trimEnd() === texto)
            if (i === -1) return // el usuario la cambió o la borró: no se toca
            ls.splice(i, 1)
            this.obs = ls.join('\n')
        },
        alternar(i) {
            const it = this.items[i]
            it.ok = ! it.ok
            it.ok ? this.anotar(this.linea(it)) : this.desanotar(this.linea(it))
        },
        get manuales() {
            return this.items.filter((it) => it.manual).length
        },
        get revisados() {
            return this.items.filter((it) => it.ok).length
        },
        abrir() {
            this.agregando = true
            this.nuevo = ''
            this.error = ''
            this.$nextTick(() => this.$refs.nuevo?.focus())
        },
        cancelar() {
            this.agregando = false
            this.error = ''
            this.$nextTick(() => this.$refs.abrir?.focus())
        },
        confirmar() {
            const nombre = this.nuevo.replace(/\s+/g, ' ').trim()
            if (nombre === '') { this.error = textos.vacio; return }
            if (/[<>]/.test(nombre)) { this.error = textos.html; return }
            if (nombre.length > nombreMax) { this.error = textos.largo; return }
            if (this.manuales >= manualesMax) { this.error = textos.max; return }
            if (this.items.some((it) => it.nombre.toLowerCase() === nombre.toLowerCase())) { this.error = textos.repetido; return }
            this.items.push({ nombre, ok: true, nota: '', manual: true })
            this.anotar('- ' + nombre)
            this.cancelar()
        },
        quitar(i) {
            const it = this.items[i]
            if (! it?.manual) return // los del catálogo solo se desmarcan
            if (it.ok) this.desanotar(this.linea(it))
            this.items.splice(i, 1)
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

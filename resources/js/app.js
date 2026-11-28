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

// % de descuento que se aplica (en centésimas): solo tipo "porcentaje" y con empresa colaboradora; entre 0 y 100.
function porcentajeDescuento($wire) {
    if (! $wire.presupuesto?.aplica || $wire.descuento_tipo !== 'porcentaje') return 0
    return Math.max(0, Math.min(10000, Dinero.centavos($wire.descuento_porcentaje)))
}

/*
 | Totales de la OT a partir del estado de Livewire ($wire.items + $wire.presupuesto), en centavos.
 | Mismo orden que CalculadorDescuento: subtotal = Σ round(cant × precio) → descuento → base → IVA → total.
 */
function totalesOt($wire) {
    const lineas = ($wire.items ?? []).map((it) => Dinero.multiplicar(Dinero.centavos(it.cantidad), Dinero.centavos(it.precio_unitario)))
    const p = $wire.presupuesto ?? {}
    const subtotal = lineas.reduce((a, b) => a + b, 0) + Dinero.centavos(p.productos)
    const descuento = Dinero.porcentaje(subtotal, porcentajeDescuento($wire))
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

/*
 | Ítem libre del presupuesto: qué le falta para estar completo. Mismas reglas que el servidor
 | (Ordenes\Formulario::reglasLineas): descripción de 3+ caracteres sin espacios a los extremos, cantidad entera >= 1
 | y precio > 0 con hasta 2 decimales.
 */
function faltaLineaLibre(it) {
    const cantidad = String(it.cantidad ?? '').trim()
    const precio = String(it.precio_unitario ?? '').trim().replace(',', '.')
    return [
        String(it.descripcion ?? '').trim().length < 3 && 'descripcion',
        ! (/^\d+$/.test(cantidad) && Number(cantidad) >= 1) && 'cantidad',
        ! (/^\d+(\.\d{1,2})?$/.test(precio) && Number(precio) > 0) && 'precio_unitario',
    ].filter(Boolean)
}

window.TallerOt = { Dinero, totalesOt, faltantesOt, faltaLineaLibre }

// Duración de los toasts (ms). Los de "Deshacer" duran BORRADO_MS.
const TOAST_MS = { normal: 4000, error: 8000 }
const BORRADO_MS = 5000
const sinMovimiento = () => window.matchMedia('(prefers-reduced-motion: reduce)').matches

function toast(detalle) {
    window.dispatchEvent(new CustomEvent('toast', { detail: detalle }))
}

/*
 | Borrado diferido con "Deshacer": la vista quita el elemento al instante y muestra un toast con "Deshacer" durante
 | BORRADO_MS. Si nadie deshace, se ejecuta el borrado en el servidor; si deshacen, se restaura y el servidor no se
 | entera. Al navegar a otra página (wire:navigate) los borrados pendientes se ejecutan antes de salir.
 |   Taller.borrarDiferido('srv-3', { mensaje, textoDeshacer, ejecutar: () => $wire.x(3), deshacer: () => … })
 */
const BorradoDiferido = {
    pendientes: new Map(),
    programar(clave, { mensaje, textoDeshacer, ejecutar, deshacer }) {
        this.ejecutar(clave) // si ya había uno con la misma clave, se confirma antes
        const temporizador = setTimeout(() => this.ejecutar(clave), BORRADO_MS)
        this.pendientes.set(clave, { ejecutar, deshacer, temporizador })
        toast({ mensaje, tipo: 'info', clave, duracion: BORRADO_MS, accion: { texto: textoDeshacer, alPulsar: () => this.deshacer(clave) } })
    },
    ejecutar(clave) {
        const p = this.pendientes.get(clave)
        if (! p) return
        clearTimeout(p.temporizador)
        this.pendientes.delete(clave)
        p.ejecutar()
    },
    deshacer(clave) {
        const p = this.pendientes.get(clave)
        if (! p) return
        clearTimeout(p.temporizador)
        this.pendientes.delete(clave)
        window.dispatchEvent(new CustomEvent('toast-cerrar', { detail: { clave } }))
        p.deshacer()
    },
    vaciar() {
        Array.from(this.pendientes.keys()).forEach((clave) => this.ejecutar(clave))
    },
}
document.addEventListener('livewire:navigating', () => BorradoDiferido.vaciar())

window.Taller = { toast, borrarDiferido: (clave, opciones) => BorradoDiferido.programar(clave, opciones) }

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

/*
 | Filtros de teclado y pegado (x-filtro="'digitos'"): quitan lo que no va mientras se escribe. Son comodidad: la
 | validación real está en el servidor (App\Support\ReglasCliente y ReglasVehiculo).
 */
const FILTROS = {
    digitos: (v) => v.replace(/\D/g, ''),
    alfanumerico: (v) => v.replace(/[^A-Za-z0-9]/g, '').toUpperCase(),
    letras: (v) => v.normalize('NFC').replace(/[^\p{Script=Latin}\s]/gu, '').replace(/\s+/g, ' ').trimStart(),
    razon: (v) => v.normalize('NFC').replace(/[^\p{Script=Latin}\d.&\-\s]/gu, '').replace(/\s+/g, ' ').trimStart(),
    correo: (v) => v.replace(/\s/g, '').toLowerCase(),
    decimal: (v) => v.replace(',', '.').replace(/[^\d.]/g, '').replace(/^(\d*\.?\d{0,2}).*$/, '$1'),
    // Se muestra ABC-1234; se guarda sin guion. Hasta 7 caracteres (autos y motos).
    placa: (v) => v.replace(/[^A-Za-z0-9]/g, '').toUpperCase().slice(0, 7).replace(/^([A-Z]{2,3})(\d.*)$/, '$1-$2'),
}

const sinTildes = (t) => String(t ?? '').normalize('NFD').replace(/\p{M}/gu, '').toLowerCase()
const espaciosLimpios = (t) => String(t ?? '').replace(/\s+/g, ' ').trim()

/*
 | Lista con viñetas "- " en un <textarea> (x-vinetas). Todo en el navegador, sin peticiones: cada cambio dispara
 | "input" para que x-model / wire:model (diferido) lo recojan. El servidor normaliza igual al guardar
 | (App\Support\TextoVinetas). Reutilizable en cualquier textarea.
 */
const VINETA = '- '
const Vinetas = {
    // Línea donde está el cursor: [inicio, fin] en el texto.
    linea(v, pos) {
        const ini = v.lastIndexOf('\n', pos - 1) + 1
        const fin = v.indexOf('\n', pos)
        return [ini, fin === -1 ? v.length : fin]
    },
    // "texto" → "- texto"; respeta la viñeta si ya la tiene ("-texto" → "- texto").
    conVineta(l) {
        const c = l.replace(/^\s*(?:[-•*]\s*)+/u, '').trim()
        return c === '' ? '' : VINETA + c
    },
    // Reemplaza [desde, hasta] por texto, deja el cursor en "cursor" (absoluto) y avisa a x-model/wire:model.
    poner(el, desde, hasta, texto, cursor) {
        const max = el.maxLength > 0 ? el.maxLength : Infinity
        let v = el.value.slice(0, desde) + texto + el.value.slice(hasta)
        if (v.length > max) v = v.slice(0, max)
        el.value = v
        const c = Math.min(cursor ?? desde + texto.length, v.length)
        el.setSelectionRange(c, c)
        el.dispatchEvent(new Event('input', { bubbles: true }))
    },
    // Primer carácter de una línea sin viñeta (escribir en un textarea vacío o en una línea nueva): antepone "- ".
    alEscribir(el, e) {
        if (! e.inputType?.startsWith('insert') || e.inputType === 'insertFromPaste' || e.inputType === 'insertLineBreak') return
        const v = el.value
        const pos = el.selectionStart
        const [ini, fin] = Vinetas.linea(v, pos)
        const l = v.slice(ini, fin)
        if (l.trim() === '' || l.startsWith('-')) return // el usuario está escribiendo su propio guion
        Vinetas.poner(el, ini, ini, VINETA, pos + VINETA.length)
    },
    alTeclear(el, e) {
        if (e.isComposing || el.selectionStart !== el.selectionEnd) return
        const v = el.value
        const pos = el.selectionStart
        const [ini, fin] = Vinetas.linea(v, pos)
        const l = v.slice(ini, fin)

        if (e.key === 'Enter' && ! e.shiftKey && ! e.ctrlKey && ! e.metaKey && ! e.altKey) {
            e.preventDefault()
            if (l.replace(/^\s*-\s*/, '') === '') {
                // Viñeta vacía: se quita la línea entera (y su salto), sin acumular "- " sueltos.
                const desde = ini > 0 ? ini - 1 : ini
                Vinetas.poner(el, desde, fin, '', desde)
                return
            }
            Vinetas.poner(el, pos, pos, '\n' + VINETA)
            return
        }
        // Backspace justo después del "- " del inicio de la línea: borra el guion completo.
        if (e.key === 'Backspace' && pos - ini === VINETA.length && v.slice(ini, pos) === VINETA) {
            e.preventDefault()
            Vinetas.poner(el, ini, pos, '', ini)
        }
    },
    // Pegar varias líneas: cada línea no vacía con su "- " (sin duplicarlo).
    alPegar(el, e) {
        const texto = e.clipboardData?.getData('text/plain')
        if (texto == null) return
        e.preventDefault()
        const lineas = texto.split(/\r\n|\r|\n/).map(Vinetas.conVineta).filter((l) => l !== '')
        if (lineas.length === 0) return
        const v = el.value
        let desde = el.selectionStart
        const hasta = el.selectionEnd
        const [ini] = Vinetas.linea(v, desde)
        const contenidoAntes = v.slice(ini, desde).replace(/^\s*-\s*/, '')
        if (lineas.length === 1 && contenidoAntes !== '') { // una frase en medio de una línea: se pega tal cual
            Vinetas.poner(el, desde, hasta, lineas[0].slice(VINETA.length))
            return
        }
        let bloque = lineas.join('\n')
        if (contenidoAntes === '') desde = ini // línea vacía (o solo "- "): el bloque ocupa su lugar
        else bloque = '\n' + bloque
        // Lo que quedaba a la derecha del cursor pasa a su propia línea, con su viñeta.
        const resto = v.slice(hasta, Vinetas.linea(v, hasta)[1])
        if (resto.trim() !== '') {
            Vinetas.poner(el, desde, hasta + resto.length, bloque + '\n' + Vinetas.conVineta(resto), desde + bloque.length)
            return
        }
        Vinetas.poner(el, desde, hasta, bloque)
    },
}

document.addEventListener('alpine:init', () => {
    const Alpine = window.Alpine

    // Contador ascendente de las tarjetas de resumen: <div x-contador="12">12</div>. 400 ms desde 0 (o desde el valor
    // anterior si cambia); con prefers-reduced-motion, el número aparece sin animar. El HTML ya trae el valor final.
    Alpine.directive('contador', (el, { expression }, { evaluateLater, effect, cleanup }) => {
        const leer = evaluateLater(expression)
        let actual = 0
        let cuadro = null
        effect(() => leer((valor) => {
            const destino = Number(valor) || 0
            cancelAnimationFrame(cuadro)
            if (sinMovimiento() || destino === actual) { el.textContent = destino; actual = destino; return }
            const desde = actual
            const inicio = performance.now()
            const paso = (ahora) => {
                const t = Math.min(1, (ahora - inicio) / 400)
                const suave = 1 - Math.pow(1 - t, 3) // ease-out
                el.textContent = Math.round(desde + (destino - desde) * suave)
                if (t < 1) cuadro = requestAnimationFrame(paso)
            }
            actual = destino
            cuadro = requestAnimationFrame(paso)
        }))
        cleanup(() => cancelAnimationFrame(cuadro))
    })

    // <textarea x-vinetas x-model="obs"> → lista con viñetas "- " (ver Vinetas arriba).
    Alpine.directive('vinetas', (el, _d, { cleanup }) => {
        const escribir = (e) => Vinetas.alEscribir(el, e)
        const teclear = (e) => Vinetas.alTeclear(el, e)
        const pegar = (e) => Vinetas.alPegar(el, e)
        el.addEventListener('input', escribir)
        el.addEventListener('keydown', teclear)
        el.addEventListener('paste', pegar)
        cleanup(() => {
            el.removeEventListener('input', escribir)
            el.removeEventListener('keydown', teclear)
            el.removeEventListener('paste', pegar)
        })
    })

    // Modal del panel (<x-modal>): abierto = propiedad de Livewire (bool o id) o estado propio abierto por un evento.
    Alpine.data('modal', ({ modelo = null, evento = null, accionCerrar = null, envio = null, fuera = false }) => ({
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
            // Si el servidor devuelve errores al guardar, el foco va al primer campo con error.
            if (envio) {
                this.$wire.$interceptMessage(envio, ({ onSuccess }) => onSuccess(({ onMorphed }) => onMorphed(() => {
                    if (this.abierto && Object.keys(this.$wire.$errors.messages() ?? {}).length) requestAnimationFrame(() => irAlPrimerError(this.$refs.caja))
                })))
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

    Alpine.directive('filtro', (el, { expression }, { evaluate, cleanup }) => {
        const limpiar = (texto) => {
            const f = FILTROS[evaluate(expression)]
            const limpio = f ? f(texto) : texto
            return el.maxLength > 0 ? limpio.slice(0, el.maxLength) : limpio
        }
        const alEscribir = (e) => {
            if (e.isComposing) return
            const limpio = limpiar(el.value)
            if (limpio === el.value) return
            const alFinal = el.selectionStart === el.value.length
            const cursor = limpiar(el.value.slice(0, el.selectionStart)).length
            el.value = limpio
            el.setSelectionRange(alFinal ? limpio.length : cursor, alFinal ? limpio.length : cursor)
        }
        // Se filtra el texto pegado ANTES de que maxlength lo recorte ("1722 2233 34" conserva sus 10 dígitos).
        const alPegar = (e) => {
            const texto = e.clipboardData?.getData('text')
            if (! texto) return
            e.preventDefault()
            el.setRangeText(texto, el.selectionStart, el.selectionEnd, 'end')
            el.dispatchEvent(new Event('input', { bubbles: true }))
        }
        el.addEventListener('input', alEscribir, true) // en captura: antes de que wire:model lea el valor
        el.addEventListener('paste', alPegar)
        cleanup(() => { el.removeEventListener('input', alEscribir, true); el.removeEventListener('paste', alPegar) })
    })

    // Campos de un cliente (<x-campos-cliente>): el tipo de documento cambia el filtro, el largo y el placeholder sin ir
    // al servidor, y limpia el número.
    Alpine.data('camposCliente', ({ prefijo, placeholders }) => ({
        placeholders,
        get datos() {
            return prefijo === '' ? this.$wire : (this.$wire[prefijo] ?? {})
        },
        get tipo() {
            return this.datos.tipo_documento || 'cedula'
        },
        set tipo(valor) {
            if (valor === this.datos.tipo_documento) return
            this.datos.tipo_documento = valor
            this.datos.numero_documento = ''
            this.$root.querySelector('[data-foco]').value = '' // lo tecleado que aún no llegó a $wire
        },
        get filtroDocumento() {
            return this.tipo === 'pasaporte' ? 'alfanumerico' : 'digitos'
        },
        get largoDocumento() {
            return { cedula: 10, ruc: 13, pasaporte: 15 }[this.tipo]
        },
    }))

    // Combobox de marca (<x-combobox-marca>): autocompletado en línea (Tab o Enter aceptan), lista filtrada en el
    // navegador y primera opción "+ Agregar marca". La marca nueva se crea en el servidor al guardar.
    Alpine.data('comboMarca', ({ marcas, modelo, textos }) => ({
        marcas,
        abierto: false,
        activo: -1,
        filtro: '',
        sugerencia: null,
        init() {
            // El valor también puede cambiar desde el servidor (editar otro registro, limpiar el formulario).
            this.$watch('valor', () => { if (document.activeElement !== this.$refs.campo) this.pintar(this.valor) })
            this.pintar(this.valor)
        },
        get valor() {
            return modelo.split('.').reduce((o, k) => o?.[k], this.$wire) ?? ''
        },
        fijar(v) {
            const partes = modelo.split('.')
            const ultima = partes.pop()
            const destino = partes.reduce((o, k) => o[k], this.$wire)
            destino[ultima] = v
        },
        pintar(v) {
            if (this.$refs.campo) this.$refs.campo.value = v
        },
        get opciones() {
            const f = sinTildes(espaciosLimpios(this.filtro))
            const lista = f === '' ? this.marcas : this.marcas.filter((m) => sinTildes(m).includes(f))
            // Las que empiezan con lo escrito van primero.
            const ordenada = f === '' ? lista : [...lista].sort((a, b) => Number(sinTildes(b).startsWith(f)) - Number(sinTildes(a).startsWith(f)))
            const exacta = this.marcas.some((m) => sinTildes(m) === f)
            const nueva = { clave: '+', nueva: true, texto: f !== '' && ! exacta ? textos.agregar_texto.replace(':texto', espaciosLimpios(this.filtro)) : textos.agregar }
            return [nueva, ...ordenada.map((m) => ({ clave: m, texto: m, nueva: false }))]
        },
        abrir() {
            if (this.abierto) return
            this.filtro = ''
            this.activo = -1
            this.abierto = true
        },
        cerrar() {
            this.abierto = false
            this.activo = -1
        },
        alEscribir(e) {
            const escrito = e.target.value
            this.filtro = escrito
            this.fijar(escrito)
            this.abierto = true
            this.activo = -1
            this.sugerencia = null
            const borrando = (e.inputType ?? '').startsWith('delete')
            if (borrando || escrito.trim() === '' || e.target.selectionStart !== escrito.length) return
            const s = this.marcas.find((m) => sinTildes(m).startsWith(sinTildes(escrito)))
            if (! s || s.length <= escrito.length) return
            this.sugerencia = s
            e.target.value = escrito + s.slice(escrito.length)
            e.target.setSelectionRange(escrito.length, s.length)
        },
        alTecla(e) {
            if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
                e.preventDefault()
                this.abrir()
                const n = this.opciones.length
                this.activo = e.key === 'ArrowDown' ? (this.activo + 1) % n : (this.activo <= 0 ? n - 1 : this.activo - 1)
                this.$nextTick(() => this.$refs.lista.querySelector('.combo-op-activa')?.scrollIntoView({ block: 'nearest' }))
                return
            }
            if (e.key === 'Escape' && this.abierto) {
                e.preventDefault() // el Esc cierra la lista, no el modal
                e.stopPropagation()
                this.cerrar()
                return
            }
            if (e.key !== 'Enter' && e.key !== 'Tab') return
            if (e.key === 'Enter') e.preventDefault() // no envía el formulario
            if (this.activo >= 0) this.elegir(this.opciones[this.activo], e.key === 'Enter')
            else if (this.sugerencia) this.elegir({ texto: this.sugerencia, nueva: false })
            else this.cerrar()
        },
        elegir(op, enfocar = true) {
            if (! op.nueva) {
                this.aceptar(op.texto)
                return
            }
            const texto = espaciosLimpios(this.filtro)
            if (texto === '') { // "+ Agregar marca" sin haber escrito nada: deja el campo listo para escribirla
                this.fijar('')
                this.pintar('')
                if (enfocar) this.$refs.campo.focus()
                return
            }
            if (! this.marcas.some((m) => sinTildes(m) === sinTildes(texto))) {
                this.marcas = [...this.marcas, texto].sort((a, b) => a.localeCompare(b, 'es'))
            }
            this.aceptar(texto)
        },
        aceptar(nombre) {
            this.fijar(nombre)
            this.pintar(nombre)
            this.$refs.campo.setSelectionRange(nombre.length, nombre.length)
            this.filtro = ''
            this.sugerencia = null
            this.cerrar()
        },
        // Al salir: la sugerencia visible se acepta; si lo escrito ya existe, queda con su nombre oficial.
        alSalir() {
            const texto = espaciosLimpios(this.$refs.campo.value)
            const oficial = this.sugerencia ?? this.marcas.find((m) => sinTildes(m) === sinTildes(texto))
            this.aceptarSinFoco(oficial ?? texto)
        },
        aceptarSinFoco(nombre) {
            if (this.valor !== nombre) this.fijar(nombre)
            this.pintar(nombre)
            this.sugerencia = null
            this.cerrar()
        },
    }))

    // Fotos por subir (<x-fotos-vehiculo>): comprime en el navegador (canvas → WebP, o JPEG si no hay) y sube a la
    // propiedad "fotos" de Livewire, una por una. Las miniaturas son inmediatas (objectURL).
    Alpine.data('fotosVehiculo', ({ max, existentes, lado, calidad, textos }) => ({
        max,
        existentes,
        textos,
        lista: [],
        aviso: '',
        arrastrando: false,
        serie: 0,
        cola: null,
        pegar: null,
        init() {
            this.cola = Promise.resolve()
            this.pegar = (e) => {
                if (this.$root.offsetParent === null) return // formulario cerrado
                const imagenes = Array.from(e.clipboardData?.items ?? []).filter((i) => i.kind === 'file' && i.type.startsWith('image/')).map((i) => i.getAsFile())
                if (! imagenes.length) return
                e.preventDefault()
                this.agregar(imagenes)
            }
            window.addEventListener('paste', this.pegar)
        },
        destroy() {
            window.removeEventListener('paste', this.pegar)
            this.lista.forEach((f) => URL.revokeObjectURL(f.url))
        },
        get libres() {
            return this.max - this.existentes - this.lista.filter((f) => f.estado !== 'error').length
        },
        alSoltar(e) {
            this.arrastrando = false
            this.agregar(e.dataTransfer.files)
        },
        agregar(archivos) {
            this.aviso = ''
            for (const archivo of Array.from(archivos)) {
                if (! archivo.type.startsWith('image/')) { this.aviso = textos.no_imagen; continue }
                if (this.libres <= 0) { this.aviso = textos.lleno; break }
                const id = ++this.serie
                this.lista.push({ id, url: URL.createObjectURL(archivo), estado: 'subiendo', progreso: 0, tmp: null })
                this.cola = this.cola.then(() => this.subir(id, archivo))
            }
            this.avisarSubiendo()
        },
        foto(id) {
            return this.lista.find((f) => f.id === id)
        },
        async subir(id, archivo) {
            if (! this.foto(id)) return // la quitó antes de subir
            try {
                const listo = await this.comprimir(archivo)
                if (! this.foto(id)) return
                await new Promise((ok, falla) => this.$wire.$uploadMultiple('fotos', [listo],
                    (nombres) => {
                        const f = this.foto(id)
                        if (f) { f.tmp = Array.isArray(nombres) ? nombres[0] : nombres; f.estado = 'lista' }
                        else this.$wire.$removeUpload('fotos', Array.isArray(nombres) ? nombres[0] : nombres) // se quitó mientras subía
                        ok()
                    },
                    falla,
                    (e) => { const f = this.foto(id); if (f) f.progreso = e.detail.progress },
                    falla,
                ))
            } catch {
                const f = this.foto(id)
                if (f) f.estado = 'error'
            } finally {
                this.avisarSubiendo()
            }
        },
        async comprimir(archivo) {
            let mapa
            try {
                mapa = await createImageBitmap(archivo, { imageOrientation: 'from-image' })
            } catch {
                return archivo // formato que el navegador no abre: el servidor decide
            }
            const escala = Math.min(1, lado / Math.max(mapa.width, mapa.height))
            const lienzo = document.createElement('canvas')
            lienzo.width = Math.max(1, Math.round(mapa.width * escala))
            lienzo.height = Math.max(1, Math.round(mapa.height * escala))
            lienzo.getContext('2d').drawImage(mapa, 0, 0, lienzo.width, lienzo.height)
            mapa.close()
            const exportar = (tipo) => new Promise((ok) => lienzo.toBlob(ok, tipo, calidad))
            let blob = await exportar('image/webp')
            if (blob?.type !== 'image/webp') blob = await exportar('image/jpeg')
            return blob ? new File([blob], blob.type === 'image/webp' ? 'foto.webp' : 'foto.jpg', { type: blob.type }) : archivo
        },
        quitar(f) {
            this.aviso = ''
            URL.revokeObjectURL(f.url)
            this.lista = this.lista.filter((x) => x.id !== f.id)
            if (f.tmp) this.$wire.$removeUpload('fotos', f.tmp)
            this.avisarSubiendo()
        },
        limpiar() {
            this.lista.forEach((f) => URL.revokeObjectURL(f.url))
            this.lista = []
            this.aviso = ''
            this.avisarSubiendo()
        },
        avisarSubiendo() {
            this.$dispatch('fotos-subiendo', this.lista.some((f) => f.estado === 'subiendo'))
        },
    }))

    // Presupuesto de la OT (chips + tabla de líneas): 0 peticiones por clic. Las líneas son $wire.items
    // (estado local de Livewire, diferido): se envían con la siguiente acción (Guardar).
    // Ítem libre: no se agrega otro hasta completar el anterior (mismas reglas que el servidor, ver lineaLibreCompleta).
    Alpine.data('presupuestoOt', ({ servicios, componente, textos, puedeBorrar = false }) => ({
        servicios,
        componente,
        textos,
        puedeBorrar,
        quitando: [],
        errores: {},
        tocados: {},
        intento: false,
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
        // Hay un ítem libre a medio llenar: el botón "+ Agregar ítem libre" queda deshabilitado.
        get libreIncompleta() {
            return this.items.some((it) => it.tipo === 'libre' && faltaLineaLibre(it).length > 0)
        },
        tocar(i, campo) {
            this.tocados = { ...this.tocados, [`${i}.${campo}`]: true }
        },
        // ¿Falta ese campo del ítem libre i? Solo se marca después de salir del campo o de intentar guardar.
        falta(i, campo) {
            const it = this.items[i]
            if (! it || it.tipo !== 'libre' || ! (this.intento || this.tocados[`${i}.${campo}`])) return false
            return faltaLineaLibre(it).includes(campo)
        },
        // Mensaje bajo el campo: el del servidor si lo hay; si no, el del navegador.
        mensaje(i, campo) {
            const it = this.items[i]
            // Un ítem libre ya corregido en el navegador deja de mostrar el error que trajo el último Guardar.
            const corregido = it?.tipo === 'libre' && ! faltaLineaLibre(it).includes(campo)
            const servidor = corregido ? '' : this.error(i, campo)
            if (servidor || ! this.falta(i, campo)) return servidor
            if (campo === 'descripcion') return String(this.items[i].descripcion ?? '').trim() === '' ? textos.descripcion : textos.descripcion_corta
            return campo === 'cantidad' ? textos.cantidad : textos.precio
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
        saliendo(s) {
            return this.quitando.includes(s.id)
        },
        /*
         | × de un servicio del catálogo (borrado diferido): NO lo agrega a la orden. Si la orden ya tenía una línea de ese
         | servicio, queda como ítem libre con su descripción y precio. "Deshacer" lo devuelve todo como estaba.
         */
        borrarServicio(s) {
            if (! this.puedeBorrar || this.saliendo(s)) return
            this.quitando = [...this.quitando, s.id]
            setTimeout(() => {
                this.quitando = this.quitando.filter((id) => id !== s.id)
                const posicion = this.servicios.findIndex((x) => x.id === s.id)
                if (posicion === -1) return
                const [quitado] = this.servicios.splice(posicion, 1)
                const convertidas = this.items.filter((it) => it.tipo === 'servicio_fijo' && Number(it.servicio_id) === Number(quitado.id))
                convertidas.forEach((it) => { it.tipo = 'libre'; it.servicio_id = null })
                window.Taller.borrarDiferido('srv-' + quitado.id, {
                    mensaje: textos.servicio_eliminado,
                    textoDeshacer: textos.deshacer,
                    ejecutar: () => this.$wire.eliminarServicioCatalogo(quitado.id),
                    deshacer: () => {
                        if (! this.servicios.some((x) => x.id === quitado.id)) this.servicios.splice(Math.min(posicion, this.servicios.length), 0, quitado)
                        convertidas.forEach((it) => {
                            if (this.items.includes(it) && it.tipo === 'libre') { it.tipo = 'servicio_fijo'; it.servicio_id = quitado.id }
                        })
                    },
                })
            }, sinMovimiento() ? 0 : 200)
        },
        agregarLibre() {
            if (this.libreIncompleta) return
            this.items.push({ tipo: 'libre', servicio_id: null, descripcion: '', cantidad: '1', precio_unitario: '' })
            const i = this.items.length - 1
            this.$nextTick(() => this.$root.querySelector(`[data-fila="${componente}-item-${i}"] input`)?.focus())
        },
        quitar(i) {
            this.items.splice(i, 1)
            // Los errores y los campos tocados son por posición: tras quitar una fila ya no corresponden.
            this.errores = {}
            this.tocados = {}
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

    // Formulario de página: tras un envío con errores, el foco va al primer campo con error.
    Alpine.data('focoEnError', (accion) => ({
        init() {
            this.$wire.$interceptMessage(accion, ({ onSuccess }) => onSuccess(({ onMorphed }) => onMorphed(() => {
                if (Object.keys(this.$wire.$errors.messages() ?? {}).length) requestAnimationFrame(() => irAlPrimerError(this.$root))
            })))
        },
    }))

    // Barra inferior de la OT: Guardar. Si el servidor devuelve errores, lleva al primer campo con error.
    Alpine.data('barraOt', () => ({
        init() {
            this.$wire.$interceptMessage('guardar', ({ onSuccess }) => onSuccess(({ onMorphed }) => onMorphed(() => {
                if (Object.keys(this.$wire.$errors.messages() ?? {}).length) {
                    requestAnimationFrame(() => irAlPrimerError(this.$root.closest('[wire\\:id]') ?? document))
                }
            })))
        },
        guardar() {
            window.dispatchEvent(new CustomEvent('ot-intento-guardar')) // el presupuesto marca los ítems libres incompletos
            this.$wire.guardar(Dinero.texto(totalesOt(this.$wire).total))
        },
    }))

    // Resumen de totales en vivo. Solo muestra; el servidor recalcula al guardar.
    Alpine.data('resumenOt', ({ requiereAsesor = false, nombresFaltantes = {}, textosDescuento = {} } = {}) => ({
        get t() {
            return totalesOt(this.$wire)
        },
        get p() {
            return this.$wire.presupuesto ?? {}
        },
        get faltan() {
            return faltantesOt(this.$wire, requiereAsesor).map((f) => nombresFaltantes[f] ?? f).join(', ')
        },
        get lineaDescuento() {
            const tipo = this.p.aplica ? this.$wire.descuento_tipo : 'ninguno'
            return (textosDescuento[tipo] ?? '').replace('__P__', this.porcentaje(Dinero.texto(porcentajeDescuento(this.$wire))))
        },
        mostrar(c) {
            return Dinero.mostrar(c)
        },
        porcentaje(v) {
            const s = String(v ?? '0')
            return s.includes('.') ? s.replace(/0+$/, '').replace(/\.$/, '') : s
        },
    }))

    // Descuento de la OT: casillas exclusivas (ninguno / ROL / %) sobre $wire, diferido.
    Alpine.data('descuentoOt', () => ({
        get tipo() {
            return this.$wire.descuento_tipo
        },
        elegir(tipo) {
            this.$wire.descuento_tipo = tipo
            if (tipo !== 'porcentaje') this.$wire.descuento_porcentaje = '0'
            else setTimeout(() => { this.$refs.porcentaje?.focus(); this.$refs.porcentaje?.select() }, 40) // cuando x-show ya lo mostró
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

    // Toasts abajo a la derecha que se van solos. detail: { mensaje, tipo, enlace, accion: { texto, alPulsar }, duracion, clave }.
    Alpine.data('toasts', (iniciales = []) => ({
        lista: [],
        n: 0,
        init() {
            iniciales.forEach(([tipo, mensaje]) => this.agregar({ mensaje, tipo }))
        },
        agregar({ mensaje, tipo = 'ok', enlace = null, accion = null, duracion = null, clave = null }) {
            if (! mensaje) return
            const id = ++this.n
            this.lista.push({ id, clave, mensaje, tipo, enlace, accion, visible: true })
            // Los errores duran más: pueden traer un código ERR-XXXXXX que el usuario quiere anotar.
            setTimeout(() => this.cerrar(id), duracion ?? (tipo === 'error' ? TOAST_MS.error : TOAST_MS.normal))
        },
        pulsar(t) {
            try { t.accion?.alPulsar?.() } finally { this.cerrar(t.id) }
        },
        cerrarClave(clave) {
            this.lista.filter((x) => clave && x.clave === clave).forEach((x) => this.cerrar(x.id))
        },
        cerrar(id) {
            const t = this.lista.find((x) => x.id === id)
            if (! t || ! t.visible) return
            t.visible = false
            setTimeout(() => { this.lista = this.lista.filter((x) => x.id !== id) }, 200)
        },
    }))

    // Agenda de citas (<x-selector-cita>): calendario mensual y franjas. Lee y escribe $wire de forma diferida (0 peticiones
    // por clic). La ocupación llega con $wire.disponibilidadCitas(mes): una petición por mes visitado. Lo que se calcula
    // aquí es solo para mostrar: el servidor (AgendaCitas) vuelve a validar día, franja y cupo al guardar.
    Alpine.data('selectorCita', ({ campoFecha, campoFranja, dias, capacidad, hoy, ahora, max, franjas, textos }) => ({
        campoFecha, campoFranja, dias, capacidad, hoy, ahora, max, franjas, textos,
        mes: hoy.slice(0, 7),
        ocupacion: {},
        cargando: false,
        errores: {},
        init() {
            const elegida = this.fechaSel
            if (elegida && elegida >= hoy && elegida <= max) this.mes = elegida.slice(0, 7)
            const leer = () => { this.errores = { ...(this.$wire.$errors.messages() ?? {}) } }
            leer()
            this.$wire.$interceptMessage(({ onSuccess }) => onSuccess(({ onMorphed }) => onMorphed(leer)))
            this.cargar()
        },
        get fechaSel() { return this.$wire.$get(this.campoFecha) || '' },
        get franjaSel() { return this.$wire.$get(this.campoFranja) || '' },
        get puedeAnterior() { return this.mes > this.hoy.slice(0, 7) },
        get puedeSiguiente() { return this.mes < this.max.slice(0, 7) },
        get tituloMes() {
            const [a, m] = this.mes.split('-').map(Number)
            return `${this.textos.meses[m - 1]} ${a}`
        },
        error(campo) { return (this.errores[campo] ?? [])[0] ?? '' },
        limpiarError(campo) {
            if (! this.errores[campo]) return
            const { [campo]: _, ...resto } = this.errores
            this.errores = resto
        },
        fechaLarga(fecha) {
            const [a, m, d] = fecha.split('-').map(Number)
            const iso = (new Date(Date.UTC(a, m - 1, d)).getUTCDay() + 6) % 7
            return this.textos.fecha_larga.replace(':dia', this.textos.dias_largos[iso]).replace(':numero', d)
                .replace(':mes', this.textos.meses[m - 1]).replace(':anio', a)
        },
        // Franjas de un día con sus cupos: ok · lleno · pasada (hoy, ya empezó).
        franjasDe(fecha) {
            const ocupadas = this.ocupacion[fecha.slice(0, 7)]?.[fecha] ?? {}
            return this.franjas.map((f) => {
                const libres = Math.max(0, this.capacidad - (ocupadas[f.hora] ?? 0))
                const pasada = fecha === this.hoy && f.hora <= this.ahora
                const estado = pasada ? 'pasada' : (libres > 0 ? 'ok' : 'lleno')
                const texto = pasada ? this.textos.pasada : libres === 0 ? this.textos.lleno
                    : libres === 1 ? this.textos.cupo : this.textos.cupos.replace(':n', libres)
                return { ...f, libres, estado, texto }
            })
        },
        get franjasDelDia() { return this.fechaSel ? this.franjasDe(this.fechaSel) : [] },
        // Celdas del mes (semana de lunes a domingo): off (no se atiende, pasada o fuera de plazo) · lleno · ok.
        get celdas() {
            const [a, m] = this.mes.split('-').map(Number)
            const desfase = (new Date(Date.UTC(a, m - 1, 1)).getUTCDay() + 6) % 7
            const total = new Date(Date.UTC(a, m, 0)).getUTCDate()
            const celdas = Array.from({ length: desfase }, (_, i) => ({ clave: `v${i}`, vacia: true, estado: 'off', numero: '', etiqueta: '' }))
            for (let d = 1; d <= total; d++) {
                const fecha = `${this.mes}-${String(d).padStart(2, '0')}`
                const iso = ((desfase + d - 1) % 7) + 1
                let estado = 'off'
                if (this.dias.includes(iso) && fecha >= this.hoy && fecha <= this.max) {
                    estado = this.franjasDe(fecha).some((f) => f.estado === 'ok') ? 'ok' : 'lleno'
                }
                const nota = estado === 'lleno' ? ` · ${this.textos.lleno}` : (estado === 'off' ? ` · ${this.textos.pasada}` : '')
                celdas.push({ clave: fecha, fecha, numero: d, estado, vacia: false, etiqueta: this.fechaLarga(fecha) + nota })
            }
            return celdas
        },
        async cargar(forzar = false) {
            const mes = this.mes
            if (! forzar && this.ocupacion[mes]) return
            this.cargando = true
            try {
                const r = await this.$wire.disponibilidadCitas(mes)
                this.ocupacion = { ...this.ocupacion, [mes]: r?.ocupacion ?? {} }
            } finally {
                if (this.mes === mes) this.cargando = false
            }
        },
        // La franja se llenó al guardar, o cambió la sede: se vuelve a pedir la ocupación del mes visible.
        recargar() {
            this.ocupacion = {}
            this.cargar(true)
        },
        mover(paso) {
            if ((paso < 0 && ! this.puedeAnterior) || (paso > 0 && ! this.puedeSiguiente)) return
            const [a, m] = this.mes.split('-').map(Number)
            const f = new Date(Date.UTC(a, m - 1 + paso, 1))
            this.mes = `${f.getUTCFullYear()}-${String(f.getUTCMonth() + 1).padStart(2, '0')}`
            this.cargando = ! this.ocupacion[this.mes]
            this.cargar()
        },
        elegirDia(c) {
            if (c.vacia || c.estado !== 'ok' || this.cargando || c.fecha === this.fechaSel) return
            this.$wire.$set(this.campoFecha, c.fecha, false)
            this.$wire.$set(this.campoFranja, '', false)
            this.limpiarError(this.campoFecha)
            this.limpiarError(this.campoFranja)
        },
        elegirFranja(f) {
            if (f.estado !== 'ok') return
            this.$wire.$set(this.campoFranja, f.hora, false)
            this.limpiarError(this.campoFranja)
        },
    }))

    // Segmentado (<x-segmentado>): radio con indicador deslizante. Diferido por defecto ($wire.prop = v); live → $wire.set.
    Alpine.data('segmentado', ({ modelo = null, valor = null, opciones = [], live = false }) => ({
        local: valor,
        get actual() {
            return modelo ? String(this.$wire[modelo] ?? '') : this.local
        },
        get estilo() {
            const i = Math.max(0, opciones.indexOf(this.actual))
            return `width: calc((100% - 6px) / ${opciones.length || 1}); transform: translateX(${i * 100}%)`
        },
        elegir(v) {
            if (v === this.actual) return
            this.local = v
            if (modelo) live ? this.$wire.set(modelo, v) : (this.$wire[modelo] = v)
            this.$dispatch('segmentado-cambio', { modelo, valor: v })
        },
        mover(paso) {
            const i = (opciones.indexOf(this.actual) + paso + opciones.length) % opciones.length
            this.elegir(opciones[i])
            this.$nextTick(() => this.$root.querySelector(`[data-valor="${CSS.escape(opciones[i])}"]`)?.focus())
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

    // Recepción de la OT: checklist + Observaciones, en el navegador (0 peticiones por clic).
    // items y obs vienen de $wire.entangle (diferido): Livewire los envía con la siguiente acción (Guardar).
    // Marcar un ítem agrega "- Nombre" en línea propia a Observaciones; desmarcarlo quita SOLO esa línea y solo
    // si sigue igual a como se agregó. Nunca toca lo que el usuario escribió.
    // Agregar un ítem nuevo lo marca y lo guarda en el catálogo (única ida al servidor, sin re-renderizar la OT).
    Alpine.data('checklistRecepcion', ({ items, obs, nombreMax, itemsMax, textos, puedeBorrar = false }) => ({
        items,
        obs,
        textos,
        puedeBorrar,
        nuevo: '',
        error: '',
        quitando: [],
        linea(it) {
            return '- ' + it.nombre
        },
        lineas() {
            return (this.obs ?? '').split('\n')
        },
        anotar(texto) {
            if (this.lineas().some((l) => l.trimEnd() === texto)) return // sin duplicados
            // Una viñeta vacía al final (Enter recién pulsado) se reutiliza: no quedan "- " sueltos.
            const o = (this.obs ?? '').replace(/(^|\n)\s*-\s*$/, '$1')
            this.obs = o === '' ? texto : (o.endsWith('\n') ? o + texto : o + '\n' + texto)
        },
        desanotar(texto) {
            const ls = this.lineas()
            const i = ls.findIndex((l) => l.trimEnd() === texto)
            if (i === -1) return // el usuario la cambió o la borró: no se toca
            ls.splice(i, 1)
            this.obs = ls.join('\n')
        },
        marcar(it, ok) {
            if (it.ok === ok) return
            it.ok = ok
            ok ? this.anotar(this.linea(it)) : this.desanotar(this.linea(it))
        },
        alternar(i) {
            if (this.saliendo(this.items[i])) return
            this.marcar(this.items[i], ! this.items[i].ok)
        },
        saliendo(it) {
            return this.quitando.includes(it.nombre)
        },
        /*
         | × del catálogo (borrado diferido): sale de la lista con animación, quita su línea de Observaciones si estaba
         | marcado y muestra "Ítem eliminado · Deshacer" 5 s. Sin Deshacer, el servidor lo borra del catálogo.
         */
        borrar(it) {
            if (! this.puedeBorrar || this.saliendo(it)) return
            this.quitando = [...this.quitando, it.nombre]
            setTimeout(() => {
                this.quitando = this.quitando.filter((n) => n !== it.nombre)
                const posicion = this.items.findIndex((x) => x.nombre === it.nombre)
                if (posicion === -1) return
                const [quitado] = this.items.splice(posicion, 1)
                const marcado = quitado.ok
                const linea = this.linea(quitado)
                const lineaEn = marcado ? this.lineas().findIndex((l) => l.trimEnd() === linea) : -1
                if (marcado) this.desanotar(linea)
                window.Taller.borrarDiferido('chk-' + sinTildes(quitado.nombre), {
                    mensaje: textos.eliminado,
                    textoDeshacer: textos.deshacer,
                    ejecutar: () => this.$wire.eliminarItemChecklist(quitado.nombre),
                    deshacer: () => {
                        if (this.buscar(quitado.nombre)) return
                        this.items.splice(Math.min(posicion, this.items.length), 0, quitado)
                        if (! marcado || this.lineas().some((l) => l.trimEnd() === linea)) return
                        // La línea vuelve a su lugar en Observaciones (o al final si el texto cambió).
                        const ls = this.lineas()
                        if ((this.obs ?? '').trim() === '' || lineaEn < 0) { this.anotar(linea); return }
                        ls.splice(Math.min(lineaEn, ls.length), 0, linea)
                        this.obs = ls.join('\n')
                    },
                })
            }, sinMovimiento() ? 0 : 200)
        },
        buscar(nombre) {
            return this.items.find((it) => sinTildes(it.nombre) === sinTildes(nombre))
        },
        async agregar() {
            let nombre = espaciosLimpios(this.nuevo)
            nombre = nombre.charAt(0).toUpperCase() + nombre.slice(1)
            if (nombre === '') { this.error = textos.vacio; return }
            if (/[<>]/.test(nombre)) { this.error = textos.html; return }
            if (nombre.length > nombreMax) { this.error = textos.largo; return }
            this.error = ''
            this.nuevo = ''
            const existente = this.buscar(nombre)
            if (existente) { // ya está en la lista: solo se marca
                this.marcar(existente, true)
                return
            }
            if (this.items.length >= itemsMax) { this.error = textos.total; return }

            this.items.push({ nombre, ok: false, nota: '', manual: false })
            this.marcar(this.buscar(nombre), true)

            const r = await this.$wire.crearItemChecklist(nombre)
            if (r?.error) { this.error = r.error; return } // queda solo en esta orden
            if (r?.nombre && r.nombre !== nombre) { // ya existía en el catálogo con otra escritura: se usa esa
                const it = this.items.find((x) => x.nombre === nombre)
                if (! it) return
                this.desanotar('- ' + nombre)
                it.nombre = r.nombre
                if (it.ok) this.anotar(this.linea(it))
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

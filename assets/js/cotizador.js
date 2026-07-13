/* =====================================================================
   CRM SMED · Cotizador (calculo en vivo)
   Moneda: PESOS COLOMBIANOS (enteros, "." = separador de miles).
   Utilidad como MARGEN SOBRE LA VENTA (libre, sin minimo obligatorio):
     precio_venta = costo / (1 - margen/100)   (lineas basadas en costo)
   SUGERIDO es solo el valor con el que nace cada linea; se puede cambiar.
   El servidor revalida y recalcula todo al guardar.
   ===================================================================== */
(function () {
  const SUGERIDO = window.MARGEN_SUGERIDO ?? 30;
  const MAX = window.MARGEN_MAXIMO ?? 99;
  const CAT = window.CATALOGO || { serv: {}, prod: {} };
  const body = document.getElementById('cotBody');
  const emptyRow = document.getElementById('cotEmpty');
  const segEl = document.getElementById('segmento');
  const descEl = document.getElementById('descuento');
  const descTipoEl = document.getElementById('descuento_tipo');
  let idx = 0;

  const parseCOP = (v) => parseInt(String(v).replace(/[^\d]/g, ''), 10) || 0;
  const parseNum = (v) => parseFloat(String(v).replace(',', '.')) || 0;
  const grp = (n) => Math.round(n || 0).toLocaleString('es-CO');
  const fmt = (n) => '$' + grp(n);

  function recalcRow(tr) {
    const esCosto = tr.querySelector('.f-escosto').value === '1';
    const base = parseCOP(tr.querySelector('.f-base').value);
    const cant = parseFloat(tr.querySelector('.f-cant').value) || 0;
    let margen = parseFloat(tr.querySelector('.f-margen').value) || 0;

    let precio;
    if (esCosto) { margen = Math.min(Math.max(margen, 0), MAX); precio = Math.round(base / (1 - margen / 100)); }
    else { precio = base; }
    const subtotal = precio * cant;
    tr.querySelector('.f-precio').textContent = fmt(precio);
    tr.querySelector('.f-subtotal').textContent = fmt(subtotal);
    tr.dataset.subtotal = subtotal;
    tr.dataset.utilidad = esCosto ? (precio - base) * cant : 0;
  }

  function descuentoMonto(sub) {
    if (descTipoEl.value === 'porcentaje') return Math.round(sub * Math.min(parseNum(descEl.value), 100) / 100);
    return parseCOP(descEl.value);
  }

  function recalcTotals() {
    let sub = 0, util = 0, subSer = 0, subProd = 0;
    body.querySelectorAll('tr.cot-row').forEach((tr) => {
      const st = parseFloat(tr.dataset.subtotal) || 0;
      sub += st;
      util += parseFloat(tr.dataset.utilidad) || 0;
      const tipo = tr.querySelector('input[name$="[tipo_origen]"]').value;
      if (tipo === 'producto') subProd += st; else subSer += st; // libre = servicio (3%)
    });
    const descMonto = descuentoMonto(sub);

    let recargo = 0;
    if (segEl.value === 'B2B' && (sub - descMonto) > 100000) recargo = Math.round(0.03 * subSer + 0.06 * subProd);
    const row = document.getElementById('rowRecargo');
    if (recargo > 0) { row.style.display = ''; document.getElementById('tRecargo').textContent = fmt(recargo); }
    else row.style.display = 'none';

    document.getElementById('tSubtotal').textContent = fmt(sub);
    document.getElementById('tTotal').textContent = fmt(Math.max(0, sub - descMonto + recargo));
    document.getElementById('tUtil').textContent = fmt(util + recargo);
  }

  function esc(s) { return String(s || '').replace(/"/g, '&quot;'); }

  function addRow(d) {
    if (emptyRow) emptyRow.style.display = 'none';
    const i = idx++;
    const esCosto = d.base_es_costo ? 1 : 0;
    const tr = document.createElement('tr');
    tr.className = 'cot-row';
    tr.innerHTML = `
      <td><input type="text" class="f-ref" name="items[${i}][referencia]" value="${esc(d.referencia)}"></td>
      <td>
        <input type="text" class="f-desc" name="items[${i}][descripcion]" value="${esc(d.descripcion)}" required>
        <input type="hidden" class="f-escosto" name="items[${i}][base_es_costo]" value="${esCosto}">
        <input type="hidden" name="items[${i}][tipo_origen]" value="${d.tipo_origen || 'libre'}">
        <input type="hidden" name="items[${i}][servicio_id]" value="${d.servicio_id || ''}">
        <input type="hidden" name="items[${i}][producto_id]" value="${d.producto_id || ''}">
      </td>
      <td><input type="text" class="f-unidad" name="items[${i}][unidad]" value="${esc(d.unidad || 'UN')}" style="max-width:64px"></td>
      <td class="num"><input type="text" inputmode="numeric" class="f-base num money" name="items[${i}][costo_base]" value="${grp(d.costo_base || 0)}"></td>
      <td class="num">${esCosto
          ? `<input type="number" class="f-margen num" name="items[${i}][margen_pct]" min="0" max="${MAX}" step="1" value="${d.margen_pct ?? SUGERIDO}">`
          : `<input type="hidden" class="f-margen" value="0"><span class="muted">—</span>`}</td>
      <td class="num f-precio">$0</td>
      <td class="num"><input type="number" class="f-cant num" name="items[${i}][cantidad]" min="0" step="1" value="${d.cantidad || 1}"></td>
      <td class="num f-subtotal">$0</td>
      <td class="num"><button type="button" class="btn btn--danger btn--xs f-del">✕</button></td>
    `;
    body.appendChild(tr);

    tr.querySelectorAll('input').forEach((inp) =>
      inp.addEventListener('input', () => { recalcRow(tr); recalcTotals(); }));
    const base = tr.querySelector('.f-base');
    base.addEventListener('blur', () => { base.value = grp(parseCOP(base.value)); });
    const fm = tr.querySelector('.f-margen');
    if (esCosto) fm.addEventListener('blur', function () {
      this.value = Math.min(Math.max(parseFloat(this.value) || 0, 0), MAX);
      recalcRow(tr); recalcTotals();
    });
    tr.querySelector('.f-del').addEventListener('click', () => {
      tr.remove(); recalcTotals();
      if (!body.querySelector('tr.cot-row') && emptyRow) emptyRow.style.display = '';
    });
    recalcRow(tr); recalcTotals();
  }

  function fromServicio(s) {
    const base = { tipo_origen: 'servicio', servicio_id: s.id, descripcion: s.nombre, referencia: s.codigo || '', unidad: 'UN', cantidad: 1, margen_pct: SUGERIDO };
    if (s.tipo_precio === 'fijo') { base.base_es_costo = 0; base.costo_base = s.precio; }
    else if (s.tipo_precio === 'variable') { base.base_es_costo = 1; base.costo_base = s.valor_visita || 0; }
    else { base.base_es_costo = 1; base.costo_base = 0; }
    return base;
  }
  function fromProducto(p) {
    return { tipo_origen: 'producto', producto_id: p.id, descripcion: p.nombre, referencia: p.codigo || '',
             unidad: 'UN', cantidad: 1, base_es_costo: 1, margen_pct: SUGERIDO,
             costo_base: (p.costo && p.costo > 0) ? p.costo : p.precio_unitario };
  }

  document.getElementById('catSelect').addEventListener('change', function () {
    const v = this.value; if (!v) return;
    const [t, id] = v.split(':');
    if (t === 'serv' && CAT.serv[id]) addRow(fromServicio(CAT.serv[id]));
    if (t === 'prod' && CAT.prod[id]) addRow(fromProducto(CAT.prod[id]));
    this.value = '';
  });
  document.getElementById('btnLibre').addEventListener('click', () =>
    addRow({ tipo_origen: 'libre', descripcion: '', referencia: '', unidad: 'UN', cantidad: 1, base_es_costo: 1, costo_base: 0, margen_pct: SUGERIDO }));

  /* ------------------------------------------------------------------
     ASUNTO (tipo de trabajo) -> filtra el selector del catalogo.
     Se ocultan las <option> que no pertenecen al asunto, y los
     <optgroup> que se quedan vacios. Sin asunto: se muestra todo.
     ------------------------------------------------------------------ */
  const asuntoSel = document.getElementById('asuntoSelect');
  const asuntoNuevo = document.getElementById('asuntoNuevo');
  const catSel = document.getElementById('catSelect');
  const ASUNTOS = window.ASUNTO_ITEMS || {};
  const NOMBRES = window.ASUNTO_NOMBRES || {};

  function filtrarCatalogo(asuntoId) {
    const rel = ASUNTOS[asuntoId];
    let permitidos = rel
      ? new Set([...(rel.serv || []).map((i) => 'serv:' + i),
                 ...(rel.prod || []).map((i) => 'prod:' + i)])
      : null; // null = sin filtro
    // Un asunto recien creado aun no tiene catalogo: mejor mostrarlo todo
    // que dejar el selector vacio.
    if (permitidos && permitidos.size === 0) permitidos = null;

    catSel.querySelectorAll('optgroup').forEach((g) => {
      let visibles = 0;
      g.querySelectorAll('option').forEach((o) => {
        const ok = !permitidos || permitidos.has(o.value);
        o.hidden = !ok;
        o.disabled = !ok;      // Safari ignora `hidden` en <option>
        if (ok) visibles++;
      });
      g.hidden = visibles === 0;
    });

    const n = permitidos ? permitidos.size : 0;
    catSel.options[0].textContent = permitidos
      ? `+ Agregar de "${NOMBRES[asuntoId]}" (${n})...`
      : '+ Agregar del catalogo...';
  }

  const btnCat = document.getElementById('btnAsuntoCat');

  // El boton "Catalogo" solo tiene sentido con un asunto elegido.
  function refrescarBtnCat() {
    if (!btnCat) return;
    const id = asuntoSel.value;
    btnCat.disabled = !id;
    if (!id) { btnCat.textContent = 'Catalogo'; return; }
    const rel = ASUNTOS[id] || { serv: [], prod: [] };
    const n = rel.serv.length + rel.prod.length;
    btnCat.textContent = n ? `Catalogo (${n})` : 'Catalogo (vacio)';
  }

  if (asuntoSel && catSel) {
    asuntoSel.addEventListener('change', function () {
      if (this.value && asuntoNuevo) asuntoNuevo.value = ''; // uno u otro, no los dos
      filtrarCatalogo(this.value);
      refrescarBtnCat();
    });
    filtrarCatalogo(asuntoSel.value); // al abrir/editar, respeta el asunto guardado
    refrescarBtnCat();
  }

  // Abre el panel para el asunto elegido, con sus items ya marcados.
  if (btnCat) btnCat.addEventListener('click', () => {
    const id = asuntoSel.value;
    if (!id) return;
    abrirModal(id, asuntoSel.options[asuntoSel.selectedIndex].text.trim());
  });

  /* Boton "Guardar": crea el asunto ya mismo y lo deja elegido en la lista. */
  const btnAdd = document.getElementById('btnAsuntoAdd');
  const addMsg = document.getElementById('asuntoAddMsg');

  function avisar(txt, error) {
    if (!addMsg) return;
    addMsg.textContent = txt;
    addMsg.style.color = error ? '#d83a3a' : '#1f9d57';
  }

  async function guardarAsunto() {
    const nombre = asuntoNuevo.value.trim();
    if (nombre === '') { avisar('Escribe un nombre.', true); asuntoNuevo.focus(); return; }

    btnAdd.disabled = true;
    avisar('Guardando...', false);

    const datos = new FormData();
    datos.append('_csrf', document.querySelector('input[name="_csrf"]').value);
    datos.append('nombre', nombre);

    try {
      const r = await fetch('asunto_add.php', { method: 'POST', body: datos });
      const d = await r.json();
      if (!d.ok) { avisar(d.error || 'No se pudo guardar.', true); return; }

      // Lo mete en el desplegable (si no estaba) y lo deja seleccionado.
      if (!asuntoSel.querySelector(`option[value="${d.id}"]`)) {
        const op = new Option(d.nombre, d.id);
        asuntoSel.add(op);
      }
      asuntoSel.value = d.id;
      NOMBRES[d.id] = d.nombre;
      ASUNTOS[d.id] = ASUNTOS[d.id] || { serv: [], prod: [] }; // aun sin catalogo propio
      filtrarCatalogo(asuntoSel.value);
      refrescarBtnCat();

      asuntoNuevo.value = '';
      avisar(d.nuevo ? `"${d.nombre}" guardado en la lista.` : `"${d.nombre}" ya existia: seleccionado.`, false);

      // Recien creado: no tiene catalogo. Se abre el panel para marcarselo ya.
      if (d.nuevo) abrirModal(d.id, d.nombre);
    } catch (e) {
      avisar('Error de conexion.', true);
    } finally {
      btnAdd.disabled = false;
    }
  }

  if (btnAdd && asuntoNuevo) {
    btnAdd.addEventListener('click', guardarAsunto);
    // Enter en el campo guarda, sin enviar la cotizacion entera.
    asuntoNuevo.addEventListener('keydown', (ev) => {
      if (ev.key === 'Enter') { ev.preventDefault(); guardarAsunto(); }
    });
  }

  /* Boton "Eliminar": quita de la lista el asunto elegido (solo admin). */
  const btnDel = document.getElementById('btnAsuntoDel');

  async function borrarAsunto() {
    const id = asuntoSel.value;
    if (!id) { avisar('Elige primero un asunto de la lista.', true); return; }
    const nombre = asuntoSel.options[asuntoSel.selectedIndex].text.trim();

    if (!confirm(`Eliminar "${nombre}" de la lista de asuntos?\n\n` +
                 'Las cotizaciones que ya lo usaban conservan su texto; solo dejan de estar enlazadas.')) return;

    btnDel.disabled = true;
    avisar('Eliminando...', false);

    const datos = new FormData();
    datos.append('_csrf', document.querySelector('input[name="_csrf"]').value);
    datos.append('id', id);

    try {
      const r = await fetch('asunto_del.php', { method: 'POST', body: datos });
      const d = await r.json();
      if (!d.ok) { avisar(d.error || 'No se pudo eliminar.', true); return; }

      const op = asuntoSel.querySelector(`option[value="${d.id}"]`);
      if (op) op.remove();
      delete ASUNTOS[d.id];
      delete NOMBRES[d.id];
      asuntoSel.value = '';
      filtrarCatalogo('');
      refrescarBtnCat();

      avisar(`"${d.nombre}" eliminado.` + (d.usos ? ` ${d.usos} documento(s) conservan el texto.` : ''), false);
    } catch (e) {
      avisar('Error de conexion.', true);
    } finally {
      btnDel.disabled = false;
    }
  }

  if (btnDel) btnDel.addEventListener('click', borrarAsunto);

  /* ------------------------------------------------------------------
     Panel: darle catalogo al asunto recien creado, sin salir de aqui.
     ------------------------------------------------------------------ */
  const modal = document.getElementById('asuntoModal');
  const modalNom = document.getElementById('asuntoModalNombre');
  const modalMsg = document.getElementById('asuntoModalMsg');
  const modalSave = document.getElementById('asuntoModalSave');
  const modalSkip = document.getElementById('asuntoModalSkip');
  let modalAsuntoId = null;

  function abrirModal(id, nombre) {
    if (!modal) return;
    modalAsuntoId = id;
    modalNom.textContent = nombre;
    modalMsg.textContent = '';
    const marcados = ASUNTOS[id] || { serv: [], prod: [] };
    modal.querySelectorAll('.ai-serv').forEach((c) => { c.checked = marcados.serv.includes(+c.value); });
    modal.querySelectorAll('.ai-prod').forEach((c) => { c.checked = marcados.prod.includes(+c.value); });
    modal.hidden = false;
    document.body.style.overflow = 'hidden';
  }

  function cerrarModal() {
    if (!modal) return;
    modal.hidden = true;
    modalAsuntoId = null;
    document.body.style.overflow = '';
  }

  async function guardarCatalogo() {
    if (!modalAsuntoId) return cerrarModal();

    const datos = new FormData();
    datos.append('_csrf', document.querySelector('input[name="_csrf"]').value);
    datos.append('asunto_id', modalAsuntoId);
    modal.querySelectorAll('.ai-serv:checked').forEach((c) => datos.append('servicios[]', c.value));
    modal.querySelectorAll('.ai-prod:checked').forEach((c) => datos.append('productos[]', c.value));

    modalSave.disabled = true;
    modalMsg.textContent = 'Guardando...';
    modalMsg.style.color = '';

    try {
      const r = await fetch('asunto_items.php', { method: 'POST', body: datos });
      const d = await r.json();
      if (!d.ok) {
        modalMsg.textContent = d.error || 'No se pudo guardar.';
        modalMsg.style.color = '#d83a3a';
        return;
      }
      ASUNTOS[d.id] = { serv: d.serv, prod: d.prod };
      if (asuntoSel.value == d.id) filtrarCatalogo(asuntoSel.value);
      refrescarBtnCat();
      avisar(`Catalogo de "${d.nombre}": ${d.serv.length} servicios, ${d.prod.length} productos.`, false);
      cerrarModal();
    } catch (e) {
      modalMsg.textContent = 'Error de conexion.';
      modalMsg.style.color = '#d83a3a';
    } finally {
      modalSave.disabled = false;
    }
  }

  if (modal) {
    modalSave.addEventListener('click', guardarCatalogo);
    modalSkip.addEventListener('click', cerrarModal);
    // Clic fuera de la tarjeta o Escape: cerrar.
    modal.addEventListener('click', (ev) => { if (ev.target === modal) cerrarModal(); });
    document.addEventListener('keydown', (ev) => {
      if (ev.key === 'Escape' && !modal.hidden) cerrarModal();
    });
  }

  descEl.addEventListener('input', recalcTotals);
  descEl.addEventListener('blur', () => {
    if (descTipoEl.value === 'monto') descEl.value = grp(parseCOP(descEl.value));
  });
  descTipoEl.addEventListener('change', recalcTotals);
  segEl.addEventListener('change', recalcTotals);

  // Normaliza pesos a enteros crudos antes de enviar (el % se deja tal cual)
  document.getElementById('cotizador').addEventListener('submit', function () {
    this.querySelectorAll('.money').forEach((inp) => { inp.value = parseCOP(inp.value); });
    descEl.value = descTipoEl.value === 'porcentaje' ? parseNum(descEl.value) : parseCOP(descEl.value);
  });

  (window.ITEMS_EXIST || []).forEach(addRow);
  if (descTipoEl.value === 'monto') descEl.value = grp(parseCOP(descEl.value));
  recalcTotals();
})();

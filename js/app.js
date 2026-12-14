$(document).ready(function () {
    const FLECHAS = {
        subiendo_rapido: '↑',
        subiendo: '↗',
        estable: '→',
        bajando: '↘',
        bajando_rapido: '↓'
    };

    let rolActual = 'paciente';
    let intervaloMonitor = null;

    // Inicializar fecha/hora actual en el formulario y filtros de reporte
    function setearFechaActual() {
        const ahora = new Date();
        ahora.setMinutes(ahora.getMinutes() - ahora.getTimezoneOffset());
        $('#fecha_hora').val(ahora.toISOString().slice(0, 16));
    }

    const hoy = new Date().toISOString().slice(0, 10);
    const inicioMes = hoy.slice(0, 8) + '01';
    $('#rep-desde').val(inicioMes);
    $('#rep-hasta').val(hoy);
    setearFechaActual();

    // Configurar la interfaz según el usuario y rol logueado
    function aplicarInterfazSesion(usuario) {
        rolActual = usuario.rol;
        $('#vista-login').addClass('oculto');
        $('.barra-superior, .contenedor').removeClass('oculto');
        $('#info-usuario').text(`${usuario.nombre} (${usuario.rol})`);

        // Si el perfil es cuidador, ocultamos el formulario de alta/edición (solo lectura)
        if (rolActual === 'cuidador') {
            $('#form-medicion').closest('.tarjeta').addClass('oculto');
        } else {
            $('#form-medicion').closest('.tarjeta').removeClass('oculto');
        }

        cargarMomentos();
        cargarMediciones();

        // Evitar duplicar intervalos si vuelve a iniciar sesión sin recargar
        if (intervaloMonitor) {
            clearInterval(intervaloMonitor);
        }
        intervaloMonitor = setInterval(cargarMediciones, 15000);
    }

    // Verificar si ya existe una sesión activa en PHP al abrir la página
    function verificarSesion() {
        $.ajax({
            url: 'api/auth.php',
            method: 'GET',
            dataType: 'json',
            success: function (res) {
                if (res.logueado) {
                    aplicarInterfazSesion(res.usuario);
                } else {
                    $('#vista-login').removeClass('oculto');
                    $('.barra-superior, .contenedor').addClass('oculto');
                }
            },
            error: function () {
                $('#vista-login').removeClass('oculto');
                $('.barra-superior, .contenedor').addClass('oculto');
            }
        });
    }

    // Enviar formulario de inicio de sesión por AJAX
    $('#form-login').on('submit', function (e) {
        e.preventDefault();

        $.ajax({
            url: 'api/auth.php',
            method: 'POST',
            data: $(this).serialize(),
            dataType: 'json',
            success: function (res) {
                if (res.exito) {
                    aplicarInterfazSesion(res.usuario);
                }
            },
            error: function (xhr) {
                const msg = xhr.responseJSON ? xhr.responseJSON.mensaje : 'Error al iniciar sesión.';
                alert(msg);
            }
        });
    });

    // Cerrar sesión por AJAX
    $('#btn-logout').on('click', function () {
        $.ajax({
            url: 'api/auth.php',
            method: 'POST',
            data: { accion: 'logout' },
            dataType: 'json',
            success: function () {
                location.reload();
            }
        });
    });

    // Navegación SPA entre pestañas sin recargar la página
    $('.btn-tab').on('click', function () {
        $('.btn-tab').removeClass('activo');
        $(this).addClass('activo');

        const vistaDestino = $(this).data('vista');
        $('.vista').addClass('oculto');
        $('#' + vistaDestino).removeClass('oculto');

        if (vistaDestino === 'vista-reportes') {
            cargarReporte();
        } else if (vistaDestino === 'vista-auditoria') {
            cargarAuditoria();
        }
    });

    // Cargar catálogo de momentos en el <select>
    function cargarMomentos() {
        $.ajax({
            url: 'api/mediciones.php',
            method: 'GET',
            data: { accion: 'momentos' },
            dataType: 'json',
            success: function (res) {
                if (res.exito) {
                    const $select = $('#id_momento');
                    $select.empty();
                    res.datos.forEach(function (m) {
                        $select.append(`<option value="${m.id_momento}">${m.descripcion}</option>`);
                    });
                }
            }
        });
    }

    // Actualizar tarjeta digital superior con la última medición
    function actualizarMonitor(ultima) {
        const $display = $('#display-glucosa');
        $display.removeClass('estado-normal estado-bajo estado-alto');

        if (!ultima) {
            $('#disp-valor').text('--');
            $('#disp-estado').text('Sin lecturas registradas');
            return;
        }

        const valor = parseInt(ultima.valor_glucosa, 10);
        const min = parseInt(ultima.rango_min, 10);
        const max = parseInt(ultima.rango_max, 10);

        $('#disp-valor').text(valor);
        $('#disp-flecha').text(FLECHAS[ultima.tendencia] || '→');
        $('#disp-fecha').text(`Última toma: ${ultima.fecha_hora} (${ultima.momento_nombre})`);

        if (valor < min) {
            $display.addClass('estado-bajo');
            $('#disp-estado').text(`ALERTA: Hipoglucemia (debajo de ${min} mg/dL)`);
        } else if (valor > max) {
            $display.addClass('estado-alto');
            $('#disp-estado').text(`ATENCIÓN: Hiperglucemia (encima de ${max} mg/dL)`);
        } else {
            $display.addClass('estado-normal');
            $('#disp-estado').text(`En rango objetivo (${min} - ${max} mg/dL)`);
        }
    }

    // Obtener listado de mediciones activas por AJAX
    function cargarMediciones() {
        $.ajax({
            url: 'api/mediciones.php',
            method: 'GET',
            dataType: 'json',
            success: function (res) {
                if (!res.exito) return;

                const $tbody = $('#tabla-mediciones');
                $tbody.empty();

                actualizarMonitor(res.datos[0] || null);

                res.datos.forEach(function (item) {
                    const botonesAccion = rolActual === 'cuidador'
                        ? '<span style="color:#64748b; font-size:0.85rem;">Solo lectura</span>'
                        : `<button type="button" class="btn-editar" data-registro='${JSON.stringify(item)}'>Editar</button>
                           <button type="button" class="btn-eliminar" data-id="${item.id_medicion}">Anular</button>`;

                    const fila = `
                        <tr>
                            <td>${item.fecha_hora}</td>
                            <td>${item.momento_nombre}</td>
                            <td><strong>${item.valor_glucosa} mg/dL</strong></td>
                            <td>${FLECHAS[item.tendencia] || '→'}</td>
                            <td>${item.insulina_unidades} U / ${item.carbohidratos_gr} g</td>
                            <td>${item.observaciones || '-'}</td>
                            <td>${botonesAccion}</td>
                        </tr>
                    `;
                    $tbody.append(fila);
                });
            },
            error: function (xhr) {
                if (xhr.status === 401) {
                    verificarSesion();
                } else {
                    console.error('Error al sincronizar mediciones con el servidor.');
                }
            }
        });
    }

    // Enviar formulario (Alta o Modificación) por AJAX
    $('#form-medicion').on('submit', function (e) {
        e.preventDefault();

        $.ajax({
            url: 'api/mediciones.php',
            method: 'POST',
            data: $(this).serialize(),
            dataType: 'json',
            success: function (res) {
                if (res.exito) {
                    resetearFormulario();
                    cargarMediciones();
                } else {
                    alert(res.mensaje);
                }
            },
            error: function (xhr) {
                const msg = xhr.responseJSON ? xhr.responseJSON.mensaje : 'Error de servidor.';
                alert(msg);
            }
        });
    });

    // Preparar formulario en modo edición
    $('#tabla-mediciones').on('click', '.btn-editar', function () {
        const reg = $(this).data('registro');
        $('#id_medicion').val(reg.id_medicion);
        $('#accion_form').val('editar');
        $('#valor_glucosa').val(reg.valor_glucosa);
        $('#id_momento').val(reg.id_momento);
        $('#tendencia').val(reg.tendencia);
        $('#fecha_hora').val(reg.fecha_hora.replace(' ', 'T').slice(0, 16));
        $('#insulina_unidades').val(reg.insulina_unidades);
        $('#carbohidratos_gr').val(reg.carbohidratos_gr);
        $('#observaciones').val(reg.observaciones);

        $('#titulo-form').text(`Editando Medición #${reg.id_medicion}`);
        $('#btn-guardar').text('Actualizar Medición');
        $('#btn-cancelar-edicion').removeClass('oculto');
        window.scrollTo({ top: 0, behavior: 'smooth' });
    });

    function resetearFormulario() {
        $('#form-medicion')[0].reset();
        $('#id_medicion').val('');
        $('#accion_form').val('crear');
        $('#titulo-form').text('Registrar Nueva Medición');
        $('#btn-guardar').text('Guardar Medición');
        $('#btn-cancelar-edicion').addClass('oculto');
        setearFechaActual();
    }

    $('#btn-cancelar-edicion').on('click', resetearFormulario);

    // Soft Delete (Anulación lógica con motivo)
    $('#tabla-mediciones').on('click', '.btn-eliminar', function () {
        const id = $(this).data('id');
        const motivo = prompt('Ingrese el motivo de anulación del registro:');
        if (motivo === null) return;

        $.ajax({
            url: 'api/mediciones.php',
            method: 'POST',
            data: { accion: 'eliminar', id_medicion: id, motivo_baja: motivo || 'Anulado por el usuario' },
            dataType: 'json',
            success: function (res) {
                if (res.exito) {
                    cargarMediciones();
                } else {
                    alert(res.mensaje);
                }
            },
            error: function (xhr) {
                const msg = xhr.responseJSON ? xhr.responseJSON.mensaje : 'No se pudo anular el registro.';
                alert(msg);
            }
        });
    });

    // Cargar reporte estadístico
    let chart24h = null;

    function cargarReporte() {
        const desde = $('#rep-desde').val();
        const hasta = $('#rep-hasta').val();

        $.ajax({
            url: 'api/reportes.php',
            method: 'GET',
            data: { tipo: 'estadisticas', desde: desde, hasta: hasta },
            dataType: 'json',
            success: function (res) {
                if (!res.exito) return;
                const d = res.datos;

                $('#subtitulo-pdf').text(`Período analizado: ${desde} al ${hasta} | Rango objetivo: ${d.rango_min || 80} - ${d.rango_max || 180} mg/dL`);

                $('#resultado-reporte').html(`
                    <div class="kpi-card"><span>Total Controles</span><strong>${d.total_mediciones}</strong></div>
                    <div class="kpi-card"><span>Promedio Glucosa</span><strong>${d.promedio_glucosa || 0} mg/dL</strong></div>
                    <div class="kpi-card"><span>Tiempo en Rango</span><strong>${d.porcentaje_en_rango}%</strong></div>
                    <div class="kpi-card"><span>Hipoglucemias</span><strong style="color:#dc2626;">${d.episodios_hipo || 0}</strong></div>
                    <div class="kpi-card"><span>Hiperglucemias</span><strong style="color:#d97706;">${d.episodios_hiper || 0}</strong></div>
                    <div class="kpi-card"><span>Insulina Total</span><strong>${d.total_insulina || 0} U</strong></div>
                `);

                // 1. Llenar tabla por momento del día
                const $tbodyMom = $('#tabla-reporte-momentos');
                $tbodyMom.empty();
                if (res.por_momento.length === 0) {
                    $tbodyMom.append('<tr><td colspan="5">Sin datos en el período seleccionado.</td></tr>');
                } else {
                    res.por_momento.forEach(function (m) {
                        $tbodyMom.append(`
                            <tr>
                                <td><strong>${m.momento}</strong></td>
                                <td>${m.cantidad}</td>
                                <td>${m.promedio} mg/dL</td>
                                <td style="color:#dc2626; font-weight:600;">${m.hipos}</td>
                                <td style="color:#d97706; font-weight:600;">${m.hipers}</td>
                            </tr>
                        `);
                    });
                }

                // 2. Armar línea de tiempo de 24 horas (00:00 a 23:00)
                const etiquetasHoras = [];
                const valoresHoras = [];
                const mapaHoras = {};

                res.por_hora.forEach(function (h) {
                    mapaHoras[parseInt(h.hora, 10)] = parseFloat(h.promedio_hora);
                });

                for (let h = 0; h < 24; h++) {
                    etiquetasHoras.push(String(h).padStart(2, '0') + ':00');
                    valoresHoras.push(mapaHoras[h] !== undefined ? mapaHoras[h] : null);
                }

                const minRef = parseInt(d.rango_min || 80, 10);
                const maxRef = parseInt(d.rango_max || 180, 10);

                if (chart24h) {
                    chart24h.destroy();
                }

                const ctx = document.getElementById('grafico-24h').getContext('2d');
                chart24h = new Chart(ctx, {
                    type: 'line',
                    data: {
                        labels: etiquetasHoras,
                        datasets: [
                            {
                                label: 'Glucosa Promedio (mg/dL)',
                                data: valoresHoras,
                                borderColor: '#0284c7',
                                backgroundColor: 'rgba(2, 132, 199, 0.15)',
                                borderWidth: 3,
                                spanGaps: true,
                                tension: 0.3,
                                fill: true
                            },
                            {
                                label: 'Límite Superior (' + maxRef + ')',
                                data: Array(24).fill(maxRef),
                                borderColor: '#f59e0b',
                                borderDash: [6, 6],
                                borderWidth: 1.5,
                                pointRadius: 0
                            },
                            {
                                label: 'Límite Inferior (' + minRef + ')',
                                data: Array(24).fill(minRef),
                                borderColor: '#ef4444',
                                borderDash: [6, 6],
                                borderWidth: 1.5,
                                pointRadius: 0
                            }
                        ]
                    },
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        scales: {
                            y: { beginAtZero: false, suggestedMin: 50, suggestedMax: 250 }
                        }
                    }
                });
            }
        });
    }

    $('#btn-imprimir-pdf').on('click', function () {
        window.print();
    });

    $('#form-reporte').on('submit', function (e) {
        e.preventDefault();
        cargarReporte();
    });

    // Cargar historial de auditoría
    function cargarAuditoria() {
        $.ajax({
            url: 'api/reportes.php',
            method: 'GET',
            data: { tipo: 'auditoria' },
            dataType: 'json',
            success: function (res) {
                if (!res.exito) return;
                const $tbody = $('#tabla-auditoria');
                $tbody.empty();

                res.datos.forEach(function (a) {
                    $tbody.append(`
                        <tr>
                            <td>${a.fecha_accion}</td>
                            <td>#${a.id_medicion}</td>
                            <td><strong>${a.accion}</strong></td>
                            <td>${a.valor_anterior ?? '-'}</td>
                            <td>${a.valor_nuevo ?? '-'}</td>
                            <td>${a.detalle}</td>
                        </tr>
                    `);
                });
            }
        });
    }

    // Punto de entrada: verificar sesión antes de cargar los datos
    verificarSesion();
});
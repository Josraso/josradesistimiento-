/**
 * josradesistimiento.js
 * Validación en el navegador, aviso de doble envío y ayudas del paso de productos.
 * El servidor vuelve a validar todo: esto solo evita viajes inútiles.
 */

(function () {
  'use strict';

  document.addEventListener('DOMContentLoaded', function () {
    var form = document.getElementById('josra-form-desistimiento');
    if (form) {
      initFormulario(form);
    }

    var formProductos = document.getElementById('josra-form-productos');
    if (formProductos) {
      initProductos(formProductos);
    }

    colocarAvisoCheckout();

    var formRetencion = document.getElementById('josra-form-retencion');
    if (formRetencion) {
      initRetencion(formRetencion);
    }
  });

  /* ============================================================
     PASO 1
     ============================================================ */

  function initFormulario(form) {
    var btnEnviar = document.getElementById('josra-btn-enviar');

    form.addEventListener('submit', function (e) {
      if (!validarFormulario(form)) {
        e.preventDefault();
        return;
      }
      bloquearBoton(btnEnviar);
    });

    var textarea = form.querySelector('#josra_comentario');
    if (textarea) {
      var counter = document.createElement('small');
      counter.className = 'josra-char-counter form-text text-muted';
      textarea.parentNode.appendChild(counter);

      var actualizarContador = function () {
        counter.textContent = (1000 - textarea.value.length) + ' caracteres restantes';
      };
      textarea.addEventListener('input', actualizarContador);
      actualizarContador();
    }
  }

  function validarFormulario(form) {
    var errores = 0;
    var nombre = form.querySelector('#josra_nombre');
    var email = form.querySelector('#josra_email');
    var ref = form.querySelector('input#josra_referencia');
    var motivo = form.querySelector('#josra_motivo');
    var comentario = form.querySelector('#josra_comentario');

    limpiarErrores(form);

    if (nombre && nombre.value.trim().length < 2) {
      marcarError(nombre, 'El nombre es obligatorio.');
      errores++;
    }
    if (email && !/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email.value.trim())) {
      marcarError(email, 'Introduce un email válido.');
      errores++;
    }
    var radiosPedido = form.querySelectorAll('input[type="radio"][name="josra_referencia"]');
    if (radiosPedido.length) {
      if (!form.querySelector('input[type="radio"][name="josra_referencia"]:checked')) {
        marcarError(form.querySelector('#josra_referencia'), 'Elige el pedido.');
        errores++;
      }
    } else if (ref && ref.value.trim() === '') {
      marcarError(ref, 'Indica el pedido.');
      errores++;
    }
    // El motivo es opcional; solo "Otro motivo" puede pedir detalle
    if (
      motivo &&
      motivo.value === 'otro' &&
      motivo.getAttribute('data-otro-obligatorio') === '1' &&
      comentario &&
      comentario.value.trim() === ''
    ) {
      marcarError(comentario, 'Has elegido "Otro motivo": cuéntanos el motivo aquí.');
      errores++;
    }

    irAlPrimerError(form, errores);
    return errores === 0;
  }

  /* ============================================================
     PASO 2: productos y fotos
     ============================================================ */

  function initProductos(form) {
    var btn = document.getElementById('josra-btn-confirmar');

    // Al cambiar las unidades, se marca el producto
    form.querySelectorAll('.josra-cantidad').forEach(function (sel) {
      sel.addEventListener('change', function () {
        var fila = sel.closest('tr');
        var check = fila ? fila.querySelector('.josra-check-linea') : null;
        if (check && !check.disabled) {
          check.checked = true;
        }
      });
    });

    form.addEventListener('submit', function (e) {
      limpiarErrores(form);
      var errores = 0;

      var marcadas = form.querySelectorAll('.josra-check-linea:checked');
      if (marcadas.length === 0) {
        var tabla = form.querySelector('.josra-tabla-productos');
        if (tabla) {
          marcarError(tabla, 'Marca al menos un producto para devolver.');
        }
        errores++;
      }

      var fotos = form.querySelector('#josra_fotos');
      if (fotos && fotos.files && fotos.files.length) {
        var max = parseInt(fotos.getAttribute('data-max'), 10) || 5;
        var maxMb = parseInt(fotos.getAttribute('data-max-mb'), 10) || 5;
        if (fotos.files.length > max) {
          marcarError(fotos, 'Puedes adjuntar como mucho ' + max + ' fotos.');
          errores++;
        } else {
          for (var i = 0; i < fotos.files.length; i++) {
            if (fotos.files[i].size > maxMb * 1024 * 1024) {
              marcarError(fotos, 'La foto "' + fotos.files[i].name + '" pesa más de ' + maxMb + ' MB.');
              errores++;
              break;
            }
          }
        }
      }

      if (errores > 0) {
        e.preventDefault();
        irAlPrimerError(form, errores);
        return;
      }
      bloquearBoton(btn);
    });
  }

  /* ============================================================
     RETENCIÓN
     ============================================================ */

  function initRetencion(form) {
    var btnConfirmar = form.querySelector('button[type="submit"]');

    form.querySelectorAll('input[type="radio"]').forEach(function (radio) {
      radio.addEventListener('change', function () {
        if (!btnConfirmar) {
          return;
        }
        if (radio.value === 'continuar') {
          btnConfirmar.textContent = 'Seguir con el desistimiento';
        } else if (radio.value === 'saldo') {
          btnConfirmar.textContent = 'Quiero el saldo en tienda';
        } else if (radio.value === 'cambio') {
          btnConfirmar.textContent = 'Quiero el cambio';
        }
      });
    });

    form.addEventListener('submit', function () {
      bloquearBoton(btnConfirmar, 'Procesando…');
    });
  }

  /* ============================================================
     CHECKOUT: aviso encima de la casilla de condiciones
     ============================================================ */

  function colocarAvisoCheckout() {
    var aviso = document.getElementById('josra-aviso-checkout');
    if (!aviso) {
      return;
    }
    var condiciones = document.getElementById('conditions-to-approve') ||
      document.querySelector('.js-conditions-to-approve');
    if (condiciones && condiciones.parentNode) {
      condiciones.parentNode.insertBefore(aviso, condiciones);
    }
  }

  /* ============================================================
     UTILIDADES
     ============================================================ */

  function bloquearBoton(btn, texto) {
    if (!btn) {
      return;
    }
    btn.disabled = true;
    btn.textContent = texto || btn.getAttribute('data-loading-text') || 'Enviando…';
  }

  function marcarError(campo, mensaje) {
    campo.classList.add('josra-field-error');
    campo.style.borderColor = '#e74c3c';
    var msg = document.createElement('div');
    msg.className = 'josra-error-msg text-danger';
    msg.style.fontSize = '12px';
    msg.style.marginTop = '4px';
    msg.textContent = mensaje;
    campo.parentNode.insertBefore(msg, campo.nextSibling);
  }

  function limpiarErrores(form) {
    form.querySelectorAll('.josra-field-error').forEach(function (el) {
      el.classList.remove('josra-field-error');
      el.style.borderColor = '';
    });
    form.querySelectorAll('.josra-error-msg').forEach(function (el) {
      el.parentNode.removeChild(el);
    });
  }

  function irAlPrimerError(form, errores) {
    if (errores > 0) {
      var primero = form.querySelector('.josra-field-error');
      if (primero && primero.scrollIntoView) {
        primero.scrollIntoView({ behavior: 'smooth', block: 'center' });
      }
    }
  }
})();

# Changelog — josradesistimiento

## 1.6.0 — 2026-12-05

**Nuevo**
- Aviso en el checkout, encima de la casilla "Acepto las condiciones": plazo de desistimiento, quién paga la devolución y enlace a la política. Se puede desactivar.
- El aviso de la ficha de producto dice también quién paga la devolución.
- Posición del botón del pie: debajo de las columnas a todo el ancho (por defecto), encima del pie, dentro de las columnas o sin mostrar.
- Formulario modelo de desistimiento con diseño nuevo y campos rellenables: se completa en el ordenador o se imprime con los recuadros visibles.

**Cambios**
- Pestaña "Devoluciones y política" reescrita: se explica para qué sirve cada campo y la página de la política se elige aquí (página CMS o enlace).
- El bloque de desistimiento del correo de confirmación del pedido va centrado y con el mismo ancho que el resto del correo.

**Arreglos**
- Salían &quot; y otros caracteres raros en el correo del pedido, el PDF, los mensajes de error y varias pantallas.
- La dirección de devolución y los textos largos se guardaban con barras y "\r\n" que se multiplicaban al guardar, y perdían los saltos de línea. Los textos ya estropeados se reparan solos al actualizar.

## 1.5.1 — 2026-12-05

**Cambios**
- El motivo es opcional (el consumidor no tiene que justificar el desistimiento). La primera opción es "Prefiero no indicarlo"; solo si elige "Otro motivo" y lo tienes configurado se le pide el detalle. En el back-office sale como "No indicado".
- Con la sesión iniciada, el formulario muestra directamente los pedidos de los que se puede desistir, con la fecha límite de cada uno; si solo hay uno, ya viene marcado. Ya no hay que escribir la referencia.
- Si el cliente con sesión no tiene ningún pedido del que desistir, en vez del formulario ve un aviso y la lista de sus pedidos recientes con el motivo de cada uno (plazo terminado, producto exento, ya solicitado...), con enlaces a sus solicitudes y a contacto.

## 1.5.0 — 2026-12-05

**Nuevo**
- Aviso de desistimiento en la ficha de producto, con el plazo, el enlace a la política de devoluciones, el formulario modelo y el botón "Desistir del contrato aquí". Tú eliges dónde sale: debajo de "Añadir al carrito", en el bloque de garantías, al final de la ficha o en una pestaña propia junto a Descripción. El texto se edita por idioma. Si el producto está exento o tiene el plazo ampliado, el aviso lo dice.
- Estados de "entregado": eliges qué estados de tu tienda significan que el cliente ya tiene el pedido. El plazo cuenta desde el día siguiente a la última vez que el pedido pasa a uno de ellos (entregas por partes: la última).
- En la ficha del pedido se ve si está entregado, desde cuándo y hasta qué día puede desistir el cliente, con un botón "Entregado hoy" y la fecha editable.
- Opción para que el botón del pedido solo salga cuando está entregado (por defecto sigue saliendo antes, como permite la ley).
- Formulario modelo de desistimiento (Anexo I.B) en PDF con los datos de la tienda, enlazado desde el aviso del producto, el formulario y el correo del pedido.
- La información de desistimiento se añade al correo de confirmación del pedido.
- Página CMS para la política de devoluciones (o URL, como antes).

**Cambios**
- El plazo ya no cuenta desde el estado "Enviado" ni desde la fecha del pedido: solo desde la entrega.
- En el detalle del pedido del cliente, el botón solo sale si queda algo por devolver, y dice hasta qué día puede desistir.

**Arreglos**
- Los correos de texto plano mostraban etiquetas HTML en nombres, direcciones y motivos.
- En PrestaShop 1.7, el botón de la ficha de producto podía salir duplicado.

## 1.4.0 — 2026-12-04

**Nuevo**
- El cliente elige qué productos devuelve y cuántas unidades. Los productos sin derecho de desistimiento o fuera de plazo salen bloqueados y con el motivo, en vez de bloquear todo el pedido. Se pueden hacer varias solicitudes del mismo pedido.
- El cliente puede adjuntar fotos (por ejemplo, si el producto llegó dañado). Se guardan fuera de la parte pública de la web y se ven en la ficha de la solicitud. Número y tamaño máximo configurables.
- Página "Mis desistimientos": el cliente con cuenta ve sus solicitudes; el invitado las busca con la referencia del pedido y su email. Puede descargar el acuse en PDF y cancelar la solicitud mientras siga pendiente.
- Correos al cliente al aprobar, rechazar (con el motivo) y reembolsar, y aviso al comercio cuando el cliente cancela. Plantillas en español e inglés.
- Fecha real de entrega: en la ficha del pedido se puede corregir el día en que el cliente lo recibió, y el plazo cuenta desde ahí.
- Plazo de reembolso (14 días desde la solicitud, art. 13). La tarea programada avisa al comercio por correo 3 días antes de que venza y muestra en la configuración sus últimas ejecuciones.
- Ficha de cada solicitud en el back-office: datos, productos con importes, fotos, acciones, notas internas e historial. La lista usa la tabla nativa de PrestaShop, con filtro por estado y búsqueda.
- Actualizaciones desde el servidor de josra: panel en la configuración y, en PrestaShop 8.1 o superior, en el gestor de módulos.

**Cambios**
- Rechazar una solicitud exige indicar el motivo, que se envía al cliente. Al rechazarla o cancelarla, el pedido vuelve al estado que tenía antes de "En desistimiento".
- La solicitud se cierra como reembolsada al pasar el pedido a los estados que elijas (por defecto "Reembolsado"), en vez de adivinarlo por el nombre del estado.
- La tarea programada ya no caduca solicitudes: el derecho del cliente no se pierde porque la tienda no responda. Las que se habían marcado como caducadas vuelven a estar pendientes.
- Las reglas por categoría se aplican a todas las categorías del producto, no solo a la principal. Al añadir una regla se comprueba que el producto, categoría, fabricante o proveedor existe y se muestra su nombre.
- "Excluir pedidos a nombre de una empresa" exige Empresa y NIF-IVA en la dirección de facturación.
- El plazo de desistimiento no se puede bajar de 14 días.

**Arreglos**
- Los transportistas, estados y grupos marcados en "Filtros y exenciones" no se guardaban.
- El enlace "Desistir" del detalle del pedido fallaba con las URL amigables desactivadas.
- Los formularios del back-office daban 404 en PrestaShop 8 y 9.
- Las plantillas de correo estaban duplicadas en dos carpetas.

## 1.3.0 — 2026-06-22
- "Otro motivo" es una entrada fija y "pedir detalle" funciona siempre.
- Filtros y exenciones por producto, categoría, fabricante, proveedor, transportista, estado de pedido y clientes B2B.
- Gestión de solicitudes en el back-office con resumen, acciones, notas e historial.
- Acuse de recibo en PDF adjunto al correo y tarea programada.

## 1.2.0 — 2026-06-22
- Configuración legal: quién paga la devolución, dirección de devolución, texto o URL de la política, remitente y Reply-To.
- Motivos de desistimiento editables por idioma.

## 1.1.0
- Estado de pedido "En desistimiento" automático y panel de la solicitud en el pedido.

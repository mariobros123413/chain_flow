# Flujo Payout Unico hasta MetodoPago Externo

## Objetivo

Documentar el flujo de un solo payout desde que entra la solicitud al core hasta el punto en que se envia la solicitud al `MetodoPago` externo.

Este documento simplifica el caso a:

- `1 solicitud payout`
- `1 item` en `prepare_payout`
- `1 RetiroPago`
- `1 TransferenciaBloque`
- `1 TransferenciaBloqueDetalle`

Aunque el código soporta lotes, aqui se describe el caso minimo y mas facil de razonar.

## Alcance

Se documentan unicamente estos steps:

- `calcComisiones`
- `calcularMontoBloqueStep`
- `comprobarCuentaDestinoBloqueStep`
- `comprobarDisponibilidadBloqueStep`
- `createRetiro`
- `buildTransferenciaBloqueInputsStep`
- `createBloque`
- `createBloqueDetalle`
- `generarPayoutMetodoPago`
- `autorizarPayoutMetodoPago`

## Importante

En el flujo real, `prepare_payout` y `authorize_payout` tienen pasos adicionales en el `PayoutStepRegistry`. Este documento los deja fuera por pedido, pero hay 3 precondiciones que **si o si** deben cumplirse para que los steps documentados funcionen:

- `ctx->meta['tnProcesadorPagos']` ya debe existir.
  Normalmente lo carga `DefinirProcesadorPagoStep`.
- `ctx->meta['tipoProceso']` ya debe existir.
  Normalmente lo carga `ValidateBloqueEstadoEnLineaStep`.
- En `authorize_payout`, el bloque deberia venir dentro de su ventana valida de autorizacion.
  Normalmente eso lo valida `ValidarExpiracionAutorizacionStep`.

## Endpoints involucrados

### 1. Preparar payout

- Controller: `PayoutProxyController@PrepararPayout`
- Operation: `prepare_payout`
- Input validado: `CreateRetiroRequest`
- DTO de entrada: `CreateRetiroBatchInput`

### 2. Autorizar payout

- Controller: `PayoutProxyController@AutorizarRetiro`
- Operation: `authorize_payout`
- Input validado: `AutorizarBloqueRequest`
- DTO de entrada: `AutorizarBloqueInput`

## Cardinalidad simplificada

Para este documento asumimos:

```text
Request prepare_payout
  -> 1 item
  -> 1 RETIROPAGO
  -> 1 TRANSFERENCIABLOQUE
  -> 1 TRANSFERENCIABLOQUEDETALLE
  -> 1 request HTTP al MetodoPago externo

Request authorize_payout
  -> 1 TransferenciaBloque
  -> 1 request HTTP al MetodoPago externo
```

## Vista general del flujo

```mermaid
flowchart TD
    A[Cliente llama prepare_payout] --> B[calcComisiones]
    B --> C[calcularMontoBloqueStep]
    C --> D[comprobarCuentaDestinoBloqueStep]
    D --> E[comprobarDisponibilidadBloqueStep]
    E --> F[createRetiro]
    F --> G[buildTransferenciaBloqueInputsStep]
    G --> H[createBloque]
    H --> I[createBloqueDetalle]
    I --> J[generarPayoutMetodoPago]
    J --> K[Cliente recibe tnTransferenciaBloque]
    K --> L[Cliente llama authorize_payout]
    L --> M[autorizarPayoutMetodoPago]
    M --> N[MetodoPago externo]
```

## Flujo detallado

## A. `prepare_payout`

### Payload de entrada esperado

El request real entra como arreglo, pero aqui lo reducimos a un solo item:

```json
[
  {
    "tcTransaccionExterna": "EXT-0001",
    "tnTipoDocumento": 1,
    "tcNumeroDocumento": "1234567",
    "tcNombreCompleto": "Juan Perez",
    "tcApellidosBeneficiario": "Perez",
    "tnMonto": 100,
    "tnPais": 26,
    "tnMoneda": 1,
    "tcEmail": "cliente@correo.com",
    "tnTelefono": 77777777,
    "tcURLNotificacion": "https://cliente/callback",
    "tnEntidadFinanciera": 12,
    "tnMetodoPago": 25,
    "tnTipoCuentaBancaria": 1,
    "tcCuentaDestino": "1234567890",
    "tcSucursalEntidadFinanciera": null,
    "tcDireccion": "Direccion ejemplo",
    "tcComentario": "EXT-0001"
  }
]
```

### Step 1. `calcComisiones`

Clase: `CalcularComisionesDatosBloqueStep`

#### Que hace

- Toma `ctx->input->items`.
- Valida que cada item tenga los campos minimos para calcular comision.
- Usa `CommissionCalculator`.
- Calcula:
  - `tnMontoCliente`
  - `tnMontoEmpresa`
  - `tnMontoMetodoPago`
  - `tnTipoComisionCliente`
  - `tnTipoComisionProveedor`
  - `tnTipoComisionMetodoPago`
- Construye `ctx->meta['taDataRetiroPago']`.

#### Tablas leidas

- `EMPRESAMETODOPAGORETIRO`
- `TIPOCOMISIONDETALLE`

#### Salida principal en contexto

```php
$ctx->meta['taDataRetiroPago'][0] = [
  'tcTransaccionExterna' => 'EXT-0001',
  'tnEmpresa' => 47,
  'tnMetodoPago' => 25,
  'tnMonto' => 100.00,
  'tnMontoCliente' => ...,
  'tnMontoEmpresa' => ...,
  'tnMontoMetodoPago' => ...,
  'tnTipoComisionCliente' => ...,
  'tnTipoComisionProveedor' => ...,
  'tnTipoComisionMetodoPago' => ...,
  ...
];
```

#### Observaciones

- Si falta un campo requerido, el flujo corta aqui.
- El step trabaja sobre `items`, pero para este documento solo existe un item.

### Step 2. `calcularMontoBloqueStep`

Clase: `CalcularMontoBloqueStep`

#### Que hace

- Suma `tnMonto` de todos los items.
- En este caso: el monto del bloque es el monto del unico payout.

#### Salida principal en contexto

```php
$ctx->meta['montoTotal'] = 100.00;
```

### Step 3. `comprobarCuentaDestinoBloqueStep`

Clase: `ComprobarCuentaDestinoBloqueStep`

#### Que hace

- Valida formato de la cuenta destino segun la entidad financiera.
- Si `tcCuentaDestino` parece un QR/base64 largo, no valida longitud real y marca que la cuenta sera resuelta por el proveedor.
- Si no es placeholder:
  - revisa longitud
  - prefijo permitido
  - caracteres permitidos
  - subentidades bancarias, si aplica

#### Tablas leidas

- `ENTIDADBANCARIAFORMATO`

#### Salida principal en contexto

```php
$ctx->meta['cuentaDestinoValidacion'][] = [
  'tcTransaccionExterna' => 'EXT-0001',
  'tcCuentaBancaria' => '1234567890',
  'tnEntidadFinanciera' => 12,
  'resultado' => [...]
];
```

#### Observaciones

- Este step no persiste nada.
- Si falla la validacion de formato, no se crea `RetiroPago`.

### Step 4. `comprobarDisponibilidadBloqueStep`

Clase: `ComprobarDisponibilidadBloqueStep`

#### Que hace

Para el payout unico realiza 3 validaciones:

1. Disponibilidad horaria del servicio.
2. Duplicidad por `tcTransaccionExterna` y empresa.
3. Que la entidad financiera este habilitada para el metodo de pago.

#### Tablas leidas

- `FERIADO`
- `DIA`
- `TIPOCOMISIONHORASTRABAJODETALLE`
- `TIPOCOMISIONHORASTRABAJO`
- `EMPRESAMETODOPAGORETIRO`
- `RETIROPAGO`
- `ESTADOPAYOUT`
- `METODOPAGOENTIDADBANCARIARETIRO`

#### Salida principal en contexto

```php
$ctx->meta['disponibilidadChecks'][] = [
  'tcTransaccionExterna' => 'EXT-0001',
  'A_disponibilidad' => [...],
];
```

Tambien puede poblar:

```php
$ctx->meta['duplicados'] = [...];
```

#### Regla importante

La validacion de duplicado mira `RETIROPAGO` por:

- `TransaccionExterna`
- `Empresa`
- estados `[1, 2, 3, 6]`

Entonces, para este flujo simplificado, una `tcTransaccionExterna` activa no puede volver a generar un nuevo `RetiroPago`.

### Step 5. `createRetiro`

Clase: `CreateRetiro`

#### Que hace

- Toma el item original.
- Toma la data de comisiones desde `ctx->meta['taDataRetiroPago']`.
- Usa `ctx->meta['tnProcesadorPagos']`.
- Convierte `tcCuentaDestino` a valor persistible con `CuentaDestinoResolver::toStorageValue`.
- Busca si ya existe un retiro idempotente.
- Si no existe, inserta un nuevo registro en `RETIROPAGO`.

#### Tabla escrita

- `RETIROPAGO`

#### Tabla leida

- `RETIROPAGO` para control de idempotencia

#### Salida principal en contexto

```php
$ctx->meta['retiros'][] = [
  'index' => 0,
  'RetiroPago' => 12345,
  'idempotent' => false,
  'tcCuentaDestinoOriginal' => '1234567890',
  'tcCuentaDestinoPersistido' => '1234567890'
];
```

#### Resultado en nuestro caso

Como solo hay un payout:

- se crea exactamente `1 RETIROPAGO`
- su PK queda disponible como `RetiroPago`

### Step 6. `buildTransferenciaBloqueInputsStep`

Clase: `BuildTransferenciaBloqueInputsStep`

#### Que hace

Construye en memoria:

- `ctx->bloque->header`
- `ctx->bloque->detalles`

#### Dependencias previas obligatorias

Este step **no funciona solo**. Necesita:

- `ctx->meta['tipoProceso']['tipoProcesoTransferencia']`
- `ctx->meta['tipoProceso']['habilitadoEnLinea']`
- `ctx->meta['tipoProceso']['cuentaBancaria']`
- `ctx->meta['tipoProceso']['entidadFinanciera']`
- `ctx->meta['retiros']`
- `ctx->meta['montoTotal']`

#### Cabecera generada

Se arma un `CreateTransferenciaBloqueInput` con:

- `Empresa`
- `TipoTransferenciaBloque = 2`
- `EntidadFinanciera` de la cuenta origen
- `CuentaBancariaEmpresa`
- `Monto = ctx->meta['montoTotal']`
- `Moneda` del retiro
- `TipoProcesoTransferencia`
- `Estado = 1`
- tipos de comision

#### Detalle generado

Como estamos documentando un solo payout:

- se crea exactamente un solo detalle
- `Serial = 1`
- `Tabla = 118`
- `NumeroTabla = RetiroPago`
- `ResultadoTransferencia = 3`

#### Salida principal en contexto

```php
$ctx->bloque->header = CreateTransferenciaBloqueInput(...);
$ctx->bloque->detalles = [
  new CreateTransferenciaBloqueDetalleInput(
    tnTransferenciaBloque: 0,
    tnSerial: 1,
    tcEmpresa: 47,
    tnMonto: 100.00,
    tnEntidadFinanciera: 12,
    tcCuentaBancaria: '1234567890',
    tnResultadoTransferencia: 3,
    tcGlosaResultado: 'EXT-0001',
    tcEmail: 'cliente@correo.com',
    tnTabla: 118,
    tnNumeroTabla: 12345,
    tnTipoComisionCliente: ...,
    tcFecha: '2026-05-15',
    tcFechaPago: '2026-05-15'
  )
];
```

### Step 7. `createBloque`

Clase: `CreateTransferenciaBloque`

#### Que hace

- Persiste la cabecera en `TRANSFERENCIABLOQUE`.
- Guarda el id generado en `ctx->transferenciaBloqueId`.

#### Tabla escrita

- `TRANSFERENCIABLOQUE`

#### Salida principal en contexto

```php
$ctx->transferenciaBloqueId = 9001;
```

#### Resultado en nuestro caso

Como solo hay un payout:

- se crea exactamente `1 TRANSFERENCIABLOQUE`

### Step 8. `createBloqueDetalle`

Clase: `CreateTransferenciaBloqueDetalle`

#### Que hace

- Recorre `ctx->bloque->detalles`.
- Setea `tnTransferenciaBloque = ctx->transferenciaBloqueId`.
- Inserta cada fila en `TRANSFERENCIABLOQUEDETALLE`.

#### Tabla escrita

- `TRANSFERENCIABLOQUEDETALLE`

#### Resultado en nuestro caso

Como solo hay un payout:

- se crea exactamente `1 TRANSFERENCIABLOQUEDETALLE`
- `NumeroTabla = RetiroPago`
- `TransferenciaBloque = ctx->transferenciaBloqueId`

### Step 9. `generarPayoutMetodoPago`

Clase: `GenerarPayoutMetodoPago`

#### Que hace

- Obtiene `UrlProyecto` y `PasoPreparar` desde `METODOPAGO`.
- Si `PasoPreparar != 1`, no llama al proveedor y usa el `transferenciaBloqueId` local como salida.
- Si `PasoPreparar == 1`, arma y envia un POST a:

```text
{UrlProyecto}/api/prepararretiro
```

#### Tabla leida

- `METODOPAGO`

#### Payload enviado al proveedor

Para 1 payout, el body efectivo del POST es una lista con un item:

```json
[
  {
    "tcTransaccionExterna": "EXT-0001",
    "tnTipoDocumento": 1,
    "tcNumeroDocumento": "1234567",
    "tcNombreCompleto": "Juan Perez",
    "tcApellidosBeneficiario": "Perez",
    "tnMonto": 100,
    "tnPais": 26,
    "tnMoneda": 1,
    "tcEmail": "cliente@correo.com",
    "tnTelefono": 77777777,
    "tcURLNotificacion": "https://cliente/callback",
    "tnEntidadFinanciera": 12,
    "tnMetodoPago": 25,
    "tnTipoCuentaBancaria": 1,
    "tcCuentaDestino": "1234567890",
    "tcSucursalEntidadFinanciera": null,
    "tcDireccion": "Direccion ejemplo",
    "tcComentario": "EXT-0001",
    "tnRetiroPago": 12345,
    "tnTransferenciaBloque": 9001,
    "tnProcesadorPagos": 3
  }
]
```

#### Headers hacia proveedor

- `Accept: application/json`
- `Content-Type: application/json`
- `Authorization`, si venia en el request original

#### Observacion importante

El step genera una `idempotency_key` interna para trazabilidad, pero **no la envia como header HTTP** al proveedor. Solo la deja en:

```php
$ctx->meta['metodo_pago_request']['idempotency_key']
```

#### Resultado local

- Si `PasoPreparar != 1`, hace:

```php
$ctx->meta['taTransferenciaBloques'] = $ctx->transferenciaBloqueId;
```

- Si el proveedor responde OK y trae `values.taTransferenciaBloques`, los guarda en:

```php
$ctx->meta['taTransferenciaBloques']
```

- Si el proveedor falla, actualiza el bloque a estado `4`.

## B. `authorize_payout`

### Payload de entrada esperado

Para el caso simplificado:

```json
{
  "taTransferenciaBloques": [9001]
}
```

Campos opcionales que pueden viajar:

- `tnMonto`
- `tcGlosaQr`
- `tnMoneda`

Esos campos solo importan para metodos de pago que, en autorizacion, permiten completar o reemplazar valores dinamicos como monto QR.

### Step 10. `autorizarPayoutMetodoPago`

Clase: `AutorizarPayoutMetodoPago`

#### Que hace antes de llamar al proveedor

- Verifica que existan bloques.
- Verifica que pertenezcan a la empresa del token.
- Verifica que el bloque este en estado `1`.
- Verifica que todos los retiros del bloque sigan en estado `1`.
- Detecta el `MetodoPago` real del bloque.
- Lee de `METODOPAGO`:
  - `UrlProyecto`
  - `PasoAutorizar`
  - `PermitirActualizar`

Si `PasoAutorizar != 1`, corta con error y no envia nada.

#### Tablas leidas

- `TRANSFERENCIABLOQUE`
- `TRANSFERENCIABLOQUEDETALLE`
- `RETIROPAGO`
- `ESTADOPAYOUT`
- `METODOPAGO`

#### Branch opcional de monto dinamico

Si:

- viene exactamente `1 transferenciaBloque`
- y el proveedor/empresa tiene configurado el parametro `tnMonto`
- y el request trae `tnMonto`

entonces el step:

- valida limite en `EMPRESARETIROLIMITE`
- recalcula comisiones
- actualiza:
  - `RETIROPAGO.Monto`, `MontoCliente`, `MontoEmpresa`, `MontoMetodoPago`
  - `TRANSFERENCIABLOQUEDETALLE.Monto`
  - `TRANSFERENCIABLOQUE.Monto`

#### Tablas adicionales leidas o actualizadas en ese branch

- `EMPRESAMETODOPAGOPARAMETRODATOS`
- `PARAMETRODATOS`
- `EMPRESARETIROLIMITE`
- `EMPRESAMETODOPAGORETIRO`
- `TIPOCOMISIONDETALLE`

#### Payload enviado al proveedor

El POST va a:

```text
{UrlProyecto}/api/autorizarretiro
```

Body base:

```json
{
  "taTransferenciaBloques": [9001]
}
```

Si entra el branch opcional de monto dinamico, el body puede convertirse en:

```json
{
  "taTransferenciaBloques": [9001],
  "tnMonto": 100,
  "tcGlosaQr": "ABC123",
  "tnMoneda": 1
}
```

#### Headers hacia proveedor

- `Accept: application/json`
- `Content-Type: application/json`
- `Authorization`, si venia en el request original

#### Observacion importante

Igual que en `generarPayoutMetodoPago`, la `idempotency_key` se calcula para trazabilidad local pero **no se envia como header HTTP**.

#### Que pasa si el proveedor responde

Si la respuesta es exitosa y devuelve estados por bloque/retiro:

- puede actualizar `TRANSFERENCIABLOQUE.Estado`
- puede actualizar `RETIROPAGO.Estado`
- puede actualizar `TRANSFERENCIABLOQUEDETALLE.ResultadoTransferencia`
- puede guardar `FechaProceso` y `HoraProceso`

La actualizacion la hace `TransferenciaBloqueRepository::actualizarBloque`.

## Estado local esperado para 1 payout

Si tomamos el caso feliz minimo:

1. `prepare_payout` crea:
   - `1 RETIROPAGO` en estado `1`
   - `1 TRANSFERENCIABLOQUE` en estado `1`
   - `1 TRANSFERENCIABLOQUEDETALLE` con `ResultadoTransferencia = 3`
2. `generarPayoutMetodoPago` envia la preparacion al proveedor o deja el bloque listo localmente.
3. `authorize_payout` envia `taTransferenciaBloques = [idBloque]` al proveedor.
4. luego del response del proveedor, el bloque y retiro pueden transicionar de estado.

## Respuesta local que devuelve `prepare_payout`

`CreateRetiroResponseBuilder` arma una lista de bloques. En nuestro caso deberia ser una lista con un solo elemento:

```json
[
  {
    "tnTransferenciaBloque": 9001,
    "tnEstado": 1,
    "tcEstadoDetalle": "Preparado",
    "tcFechaPreparacion": "2026-05-15",
    "tcHoraPreparacion": "10:30:00",
    "taRetiros": [12345]
  }
]
```

## Respuesta local que devuelve `authorize_payout`

`AutorizarTransferenciaResponseBuilder` arma una estructura equivalente:

```json
[
  {
    "tnTransferenciaBloque": 9001,
    "tnEstado": 2,
    "tcEstadoDetalle": "Procesado",
    "tcFechaPreparacion": "2026-05-15",
    "tcHoraPreparacion": "10:30:00",
    "taRetiros": [12345]
  }
]
```

El `tnEstado` final depende de lo que devuelva el proveedor y de si `PermitirActualizar = 1`.

## Contexto que va quedando armado

Resumen de las piezas importantes del `PayoutContext`:

```php
$ctx->meta['taDataRetiroPago'];          // sale de calcComisiones
$ctx->meta['montoTotal'];                // sale de calcularMontoBloqueStep
$ctx->meta['cuentaDestinoValidacion'];   // sale de comprobarCuentaDestinoBloqueStep
$ctx->meta['disponibilidadChecks'];      // sale de comprobarDisponibilidadBloqueStep
$ctx->meta['retiros'];                   // sale de createRetiro
$ctx->bloque->header;                    // sale de buildTransferenciaBloqueInputsStep
$ctx->bloque->detalles;                  // sale de buildTransferenciaBloqueInputsStep
$ctx->transferenciaBloqueId;             // sale de createBloque
$ctx->meta['taTransferenciaBloques'];    // sale de generarPayoutMetodoPago / autorizarPayoutMetodoPago
```

## Tablas usadas por el flujo

## 1. Tablas transaccionales

Las siguientes son las tablas donde este flujo lee o escribe datos de negocio.

### `RETIROPAGO`

Rol:

- representa el payout individual

Operacion en este flujo:

- `read`
- `insert`
- `update` en autorizacion opcional o al sincronizar estados del proveedor

Columnas tocadas por el flujo:

| Columna | Tipo logico | Uso |
| --- | --- | --- |
| `RetiroPago` | int PK | id del payout |
| `TransaccionExterna` | string | referencia externa de idempotencia funcional |
| `TipoDocumentoIdentidad` | int | documento del beneficiario |
| `Empresa` | int | empresa dueña del payout |
| `MetodoPago` | int | metodo de pago |
| `Fecha` | date | fecha de creacion |
| `Hora` | time | hora de creacion |
| `NumeroDocumento` | string | documento del beneficiario |
| `ConsultaEstado` | int | flag de consulta |
| `DatoRequerido` | mixed/int | campo heredado del modelo |
| `NombresBeneficiario` | string | nombre beneficiario |
| `ApellidosBeneficiario` | string | apellido beneficiario |
| `Monto` | decimal | monto base del retiro |
| `MontoCliente` | decimal | comision cliente |
| `MontoEmpresa` | decimal | comision empresa/proveedor |
| `MontoMetodoPago` | decimal | comision metodo de pago |
| `Pais` | int | pais |
| `Moneda` | int | moneda |
| `Email` | string nullable | email beneficiario |
| `Telefono` | int/string nullable | telefono |
| `URLNotificacion` | string nullable | callback cliente |
| `EntidadFinanciera` | int | banco destino |
| `SucursalEntidadFinanciera` | string nullable | sucursal |
| `TipoCuentaBancaria` | int | tipo de cuenta |
| `NumeroCuentaBancaria` | string | cuenta persistida o placeholder |
| `Direccion` | string nullable | direccion |
| `Comentario` | string nullable | comentario |
| `RetenerRetiro` | int | flag |
| `Estado` | int | estado payout |
| `CodigoClienteEmpresa` | string nullable | codigo cliente empresa |
| `ProcesadorPagos` | int | procesador asociado |
| `Usr` | int/string nullable | usuario/proyecto |
| `UsrFecha` | date | fecha usr |
| `UsrHora` | time | hora usr |
| `FechaProcesado` | date nullable | fecha procesado por proveedor |
| `HoraProcesado` | time nullable | hora procesado por proveedor |

### `TRANSFERENCIABLOQUE`

Rol:

- cabecera del bloque que agrupa el payout a autorizar

Operacion en este flujo:

- `read`
- `insert`
- `update`

Columnas tocadas por el flujo:

| Columna | Tipo logico | Uso |
| --- | --- | --- |
| `TransferenciaBloque` | int PK | id del bloque |
| `Fecha` | date | fecha de preparacion |
| `Empresa` | int | empresa dueña del bloque |
| `TipoTransferenciaBloque` | int | tipo fijo del bloque |
| `FechaProceso` | date nullable | fecha de proceso/proveedor |
| `HoraProceso` | time nullable | hora de proceso/proveedor |
| `EntidadFinanciera` | int | banco origen configurado |
| `CuentaBancariaEmpresa` | string/int | cuenta origen empresa |
| `Monto` | decimal | monto del bloque |
| `Moneda` | int | moneda |
| `TipoProcesoTransferencia` | int | tipo proceso transferencia |
| `Estado` | int | estado del bloque |
| `TipoComisionEmpresa` | decimal/int | tipo comision empresa |
| `TipoComisionMetodoPago` | decimal/int | tipo comision metodo de pago |
| `TipoComisionCliente` | decimal/int | tipo comision cliente |
| `Usr` | int/string nullable | usuario/proyecto |
| `UsrFecha` | date | fecha usr |
| `UsrHora` | time | hora usr |

### `TRANSFERENCIABLOQUEDETALLE`

Rol:

- relaciona el bloque con el `RetiroPago`

Operacion en este flujo:

- `read`
- `insert`
- `update`

Columnas tocadas por el flujo:

| Columna | Tipo logico | Uso |
| --- | --- | --- |
| `TransferenciaBloque` | int FK | id del bloque |
| `Serial` | int | orden interno del detalle |
| `Empresa` | int/string | empresa |
| `Monto` | decimal | monto del detalle |
| `EntidadFinanciera` | int | banco destino |
| `CuentaBancaria` | string | cuenta destino persistida |
| `ResultadoTransferencia` | int | resultado/estado detalle |
| `GlosaResultado` | string | glosa, aqui usa `tcTransaccionExterna` |
| `Email` | string nullable | email |
| `Tabla` | int | tipo de entidad relacionada, aqui `118` |
| `NumeroTabla` | int | id de `RetiroPago` |
| `TipoComisionCliente` | decimal | tipo comision cliente |
| `Fecha` | date | fecha del detalle |
| `FechaPago` | date | fecha de pago |

### `ESTADOPAYOUT`

Rol:

- catalogo descriptivo de estados

Operacion en este flujo:

- `read`

Columnas tocadas por el flujo:

| Columna | Tipo logico | Uso |
| --- | --- | --- |
| `EstadoPayout` | int PK | id del estado |
| `Nombre` | string | descripcion del estado |

## 2. Tablas de configuracion y validacion

Estas tablas no representan la transaccion misma, pero son necesarias para validar o completar el flujo.

### `EMPRESAMETODOPAGORETIRO`

| Columna | Uso |
| --- | --- |
| `Empresa` | empresa |
| `MetodoPago` | metodo habilitado |
| `Estado` | habilitacion |
| `TipoComisionCliente` | tipo comision cliente |
| `TipoComisionProveedor` | tipo comision empresa/proveedor |
| `TipoComisionMetodoPago` | tipo comision metodo pago |
| `HorarioOnLine` | horario operativo |

### `TIPOCOMISIONDETALLE`

| Columna | Uso |
| --- | --- |
| `TipoComision` | id de tipo de comision |
| `Hasta` | rango maximo para el monto |
| `Unidad` | fija o porcentual |
| `Valor` | importe o porcentaje |

### `ENTIDADBANCARIAFORMATO`

| Columna | Uso |
| --- | --- |
| `EntidadBancaria` | entidad financiera |
| `CantidadDigitos` | longitud permitida |
| `SubEntidadBancaria` | subentidad opcional |
| `FormatoCuentaInicio` | prefijo valido |
| `CaracteresPermitidosCuenta` | whitelist de caracteres |

### `FERIADO`

| Columna | Uso |
| --- | --- |
| `Fecha` | determina si es feriado |

### `DIA`

| Columna | Uso |
| --- | --- |
| `Dia` | id dia |
| `Nombre` | nombre del dia |

### `TIPOCOMISIONHORASTRABAJO`

| Columna | Uso |
| --- | --- |
| `TipoComisionHorasTrabajo` | id horario |
| `Estado` | habilitado |

### `TIPOCOMISIONHORASTRABAJODETALLE`

| Columna | Uso |
| --- | --- |
| `TipoComisionHorasTrabajo` | FK horario |
| `Dia` | dia de aplicacion |
| `HoraInicio` | inicio ventana |
| `HoraFin` | fin ventana |

### `METODOPAGOENTIDADBANCARIARETIRO`

| Columna | Uso |
| --- | --- |
| `MetodoPago` | metodo pago |
| `EntidadBancaria` | banco permitido |

### `METODOPAGO`

| Columna | Uso |
| --- | --- |
| `MetodoPago` | id metodo pago |
| `UrlProyecto` | base URL del proveedor |
| `PasoPreparar` | define si se llama al proveedor en preparacion |
| `PasoAutorizar` | define si se llama al proveedor en autorizacion |
| `PermitirActualizar` | define si el proveedor puede actualizar estados locales |
| `TiempoDeVida` | vida util para autorizar |
| `PayoutMultiple` | si soporta multiples payouts |

### `EMPRESARETIROLIMITE`

| Columna | Uso |
| --- | --- |
| `Empresa` | empresa |
| `MetodoPago` | metodo |
| `EntidadBancaria` | banco |
| `Moneda` | moneda |
| `MontoLimite` | limite monto |
| `Estado` | habilitado |

### `EMPRESAMETODOPAGOPARAMETRODATOS`

| Columna | Uso |
| --- | --- |
| `Empresa` | empresa |
| `MetodoPago` | metodo |
| `ParametroDatos` | parametro configurable |
| `Estado` | habilitado |
| `EsRequerido` | requerido/opcional |
| `ValorDefecto` | valor por defecto |

### `PARAMETRODATOS`

| Columna | Uso |
| --- | --- |
| `ParametroDatos` | id parametro |
| `Descripcion` | nombre logico del campo, por ejemplo `tnMonto` |
| `Estado` | habilitado |

## Resumen ejecutivo

En el caso simplificado de un solo payout, el flujo real se puede leer asi:

1. Se calcula comision del retiro.
2. Se calcula el monto del bloque.
3. Se valida la cuenta destino.
4. Se valida disponibilidad, horario, duplicidad y entidad habilitada.
5. Se crea `RETIROPAGO`.
6. Se construye un bloque en memoria con un solo detalle apuntando al `RetiroPago`.
7. Se persiste `TRANSFERENCIABLOQUE`.
8. Se persiste `TRANSFERENCIABLOQUEDETALLE`.
9. Se envia `prepare` al proveedor, o se deja listo localmente si el metodo no requiere ese paso.
10. Luego se envia `authorize` al proveedor con `taTransferenciaBloques`.

La relacion simplificada final queda asi:

```text
1 item request
  -> 1 RetiroPago
  -> 1 TransferenciaBloque
  -> 1 TransferenciaBloqueDetalle
  -> 1 llamada prepare al MetodoPago
  -> 1 llamada authorize al MetodoPago
```

## Nota sobre la estructura de tablas

No hay migraciones de estas tablas en el repo. La estructura listada arriba esta reconstruida desde:

- DTOs
- repositorios
- queries `select`
- `insert` y `update`
- response builders del flujo

Es decir: documenta con alta fidelidad las **columnas realmente usadas por este flujo**, no necesariamente el schema historico completo de cada tabla.

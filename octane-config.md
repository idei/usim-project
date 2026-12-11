# RoadRunner: configuración y arquitectura (`rr.yaml`)

## 1. Introducción

RoadRunner es un servidor de aplicaciones PHP de alto rendimiento, escrito en Go. Permite ejecutar aplicaciones PHP mediante procesos persistentes (*workers*), evitando la inicialización completa del framework en cada solicitud HTTP.

El archivo `rr.yaml` contiene la configuración del servidor y sus diferentes subsistemas.

Entre otras cosas, permite configurar:

- La comunicación entre RoadRunner y sus procesos PHP.
- El servidor HTTP y sus opciones.
- La cantidad de workers disponibles.
- La ejecución de trabajos en segundo plano (Jobs).
- El almacenamiento temporal de datos mediante KV.
- La exposición de métricas para monitoreo.

## 2. Configuración general

```yaml
version: '3'
```

Indica la versión del formato de configuración utilizado por RoadRunner.

Es importante distinguirla de la versión del servidor RoadRunner: este valor no indica que se esté utilizando RoadRunner 3.3.2.

## 3. RPC: comunicación interna

```yaml
rpc:
    listen: 'tcp://127.0.0.1:6001'
```

RPC (*Remote Procedure Call*) establece el canal de comunicación entre el servidor RoadRunner y sus procesos o herramientas de administración.

**Parámetros:**

- `listen`: dirección y puerto donde escucha el servicio RPC.

En este ejemplo:

- `127.0.0.1`: solamente acepta conexiones locales.
- `6001`: puerto utilizado para la comunicación.

**¿Para qué sirve?**

Permite que los componentes PHP y las herramientas de administración interactúen con RoadRunner.

**Recomendación:** mantenerlo en `127.0.0.1` en instalaciones convencionales. No es conveniente exponer este servicio directamente a Internet.

## 4. Server: ejecución de procesos PHP

```yaml
server:
    command: 'php app.php'
    relay: pipes
```

Esta sección define cómo RoadRunner inicia y se comunica con los procesos PHP.

### command

Es el comando que ejecuta cada worker.

En este caso:

```bash
php app.php
```

El archivo `app.php` es el punto de entrada del worker PHP.

En una aplicación Laravel administrada por Octane, este comando debe corresponder al mecanismo de arranque de Octane. No debe asumirse que el `app.php` genérico generado por RoadRunner es el punto de entrada correcto para Laravel.

### relay

```yaml
relay: pipes
```

Define el mecanismo de comunicación entre RoadRunner y los procesos PHP.

`pipes` utiliza tuberías del sistema operativo para intercambiar información entre ambos procesos.

Es el mecanismo habitual para la comunicación entre RoadRunner y sus workers.

## 5. HTTP: servidor web

```yaml
http:
    address: '0.0.0.0:8080'
    middleware:
        - gzip
        - static
    static:
        dir: public
        forbid:
            - .php
            - .htaccess
    pool:
        num_workers: 1
        supervisor:
            max_worker_memory: 100
```

Esta es una de las secciones más importantes para una aplicación Laravel.

### address

```yaml
address: '0.0.0.0:8080'
```

Define la dirección IP y el puerto donde escucha el servidor HTTP.

- `0.0.0.0`: acepta conexiones desde todas las interfaces de red.
- `8080`: puerto HTTP utilizado por RoadRunner.

En producción, normalmente Nginx se ubica delante de RoadRunner y recibe las conexiones HTTPS.

### middleware

```yaml
middleware:
    - gzip
    - static
```

Define los middleware nativos de RoadRunner que procesan las solicitudes HTTP.

**gzip**

Comprime las respuestas HTTP utilizando Gzip cuando corresponde y el cliente lo admite.

Esto reduce el tamaño de las respuestas y puede mejorar los tiempos de transferencia.

**static**

Permite servir archivos estáticos directamente desde RoadRunner, sin pasar por los workers PHP.

Por ejemplo:

- Imágenes.
- Hojas de estilo CSS.
- Archivos JavaScript.
- Fuentes tipográficas.

### static

```yaml
static:
    dir: public
    forbid:
        - .php
        - .htaccess
```

Configura el directorio desde el cual se sirven los archivos estáticos.

`dir: public` indica que se utiliza el directorio público de la aplicación.

`forbid` establece extensiones o nombres de archivos que no deben servirse.

Es una medida de seguridad importante: evita exponer archivos PHP y archivos `.htaccess` mediante el servidor estático.

En Laravel hay que comprobar que esta configuración no permita acceder a archivos sensibles ni interfiera con las rutas de la aplicación.

### pool

```yaml
pool:
    num_workers: 1
    supervisor:
        max_worker_memory: 100
```

Configura el conjunto de procesos PHP encargados de atender las solicitudes HTTP.

**num_workers**

Indica cuántos procesos PHP se ejecutarán simultáneamente.

En este ejemplo solamente existe un worker HTTP.

En producción conviene ajustar este valor según:

- Cantidad de núcleos de CPU.
- Memoria RAM disponible.
- Consumo de memoria de Laravel.
- Concurrencia esperada.

**max_worker_memory**

Establece el límite de memoria del worker, expresado en megabytes.

Cuando un worker alcanza el límite configurado, el supervisor puede reemplazarlo para evitar un crecimiento excesivo de memoria.

No debe confundirse con el límite de memoria de PHP (`memory_limit`).

## 6. Jobs: procesamiento en segundo plano

```yaml
jobs:
    pool:
        num_workers: 2
        supervisor:
            max_worker_memory: 100
    consume:
        - local
    pipelines:
        local:
            driver: memory
            config:
                priority: 10
                prefetch: 10
```

Esta sección configura el subsistema de trabajos de RoadRunner.

Permite ejecutar tareas asincrónicas sin bloquear la atención de solicitudes HTTP.

### pool

```yaml
pool:
    num_workers: 2
```

Indica que RoadRunner utilizará dos workers para procesar trabajos.

### consume

```yaml
consume:
    - local
```

Indica qué pipelines serán consumidos por los workers.

En este caso, los workers procesarán los trabajos de la pipeline `local`.

### pipelines

```yaml
pipelines:
    local:
        driver: memory
        config:
            priority: 10
            prefetch: 10
```

Define las colas o pipelines de trabajos.

**driver**

Indica que se utiliza una cola en memoria.

Es útil para pruebas y tareas temporales, pero los trabajos pueden perderse si se detiene o reinicia el servidor.

Para trabajos que requieren persistencia, debe utilizarse un mecanismo de almacenamiento adecuado.

**priority**

Define la prioridad de la pipeline.

**prefetch**

Indica cuántos trabajos puede obtener anticipadamente el consumidor.

Esto permite reducir la sobrecarga de comunicación, aunque debe ajustarse según el consumo de memoria y la naturaleza de los trabajos.

**Importante para Laravel:** esta configuración no reemplaza automáticamente el sistema de colas de Laravel. Si Laravel utiliza su propio `queue:work` o `queue:listen`, debe configurarse y administrarse de manera independiente, salvo que se implemente expresamente una integración con el subsistema Jobs de RoadRunner.

## 7. KV: almacenamiento clave-valor

```yaml
kv:
    local:
        driver: memory
        config: {}
```

KV (*Key-Value*) proporciona un mecanismo de almacenamiento de datos mediante pares clave-valor.

En este ejemplo:

- `local`: nombre del almacenamiento.
- `driver: memory`: utiliza memoria RAM.
- `config: {}`: no requiere parámetros adicionales.

**¿Para qué puede utilizarse?**

- Almacenar información temporal.
- Compartir determinados datos entre componentes compatibles.
- Mantener información de corta duración.
- Implementar mecanismos de caché específicos.

Al utilizar memoria, los datos no son persistentes y se pierden al reiniciar el servidor.

No debe confundirse con Laravel Cache ni asumirse que ambos sistemas comparten automáticamente sus datos.

## 8. Metrics: monitoreo

```yaml
metrics:
    address: '127.0.0.1:2112'
```

Habilita el endpoint de métricas de RoadRunner.

El servicio escucha en el puerto `2112` y solamente acepta conexiones locales.

Las métricas pueden utilizarse para monitorear aspectos como:

- Estado del servidor.
- Actividad de los workers.
- Cantidad de procesos.
- Rendimiento de los subsistemas.
- Consumo y comportamiento operativo.

Este endpoint puede integrarse con Prometheus y herramientas de visualización como Grafana.

En producción conviene mantenerlo protegido y evitar su exposición pública.

## 9. Arquitectura de despliegue con Laravel Octane

En una instalación de producción, Nginx puede actuar como proxy inverso, recibir las conexiones HTTPS y derivarlas a RoadRunner.

RoadRunner administra los procesos PHP persistentes, mientras que Laravel Octane adapta el ciclo de vida de Laravel para trabajar con ellos.

### Diagrama de arquitectura

```mermaid
flowchart TB
    CLIENT["Clientes HTTP / Navegadores"]

    subgraph SERVER["Servidor de aplicaciones"]
        NGINX["Nginx<br/>HTTPS / SSL / Reverse Proxy"]

        subgraph RR["RoadRunner"]
            HTTP["Servidor HTTP<br/>Puerto 8080"]
            POOL["Pool de workers PHP"]

            W1["Worker 1"]
            W2["Worker 2"]
            W3["Worker N"]

            RPC["RPC<br/>Puerto 6001"]
            METRICS["Metrics<br/>Puerto 2112"]
        end

        OCTANE["Laravel Octane"]
        APP["Aplicación Laravel / USIM"]

        subgraph SERVICES["Servicios de aplicación"]
            DB[("Base de datos")]
            QUEUE["Laravel Queue"]
            CACHE[("Laravel Cache")]
        end

        JOBS["Queue Workers"]
        SUP["Supervisor / systemd"]
    end

    CLIENT -->|"HTTPS"| NGINX
    NGINX -->|"HTTP"| HTTP
    HTTP --> POOL

    POOL --> W1
    POOL --> W2
    POOL --> W3

    W1 --> OCTANE
    W2 --> OCTANE
    W3 --> OCTANE

    OCTANE --> APP
    APP --> DB
    APP --> QUEUE
    APP --> CACHE

    QUEUE --> JOBS
    JOBS --> DB

    SUP -.->|"Supervisa"| RR
    SUP -.->|"Supervisa"| JOBS

    RPC -.->|"Administración"| RR
    METRICS -.->|"Monitoreo"| RR
```

### Consideraciones sobre el diagrama

- Nginx recibe las conexiones externas y las deriva a RoadRunner.
- RoadRunner distribuye las solicitudes entre sus workers.
- Cada worker mantiene una instancia persistente del entorno de ejecución de Laravel.
- Octane administra la integración entre Laravel y RoadRunner.
- Laravel utiliza sus servicios habituales de base de datos, caché y colas.
- Laravel Queue puede funcionar mediante procesos independientes.
- Supervisor o systemd mantiene activos los procesos.
- RPC y Metrics son servicios internos que deben permanecer protegidos.

## 10. Recomendaciones para producción

La configuración generada automáticamente es un punto de partida, no una configuración definitiva para producción.

| Componente | Recomendación |
|---|---|
| RPC | Mantenerlo en localhost. |
| HTTP | Utilizar Nginx como proxy inverso. |
| HTTPS | Gestionarlo mediante Nginx. |
| Workers HTTP | Ajustarlos según CPU y RAM. |
| Memoria | Establecer límites apropiados para cada worker. |
| Jobs | Utilizar almacenamiento persistente cuando sea necesario. |
| KV | No utilizar memoria para datos que deban persistir. |
| Metrics | Integrar con Prometheus y mantener protegido el endpoint. |
| Procesos | Administrarlos mediante Supervisor o systemd. |

### Consideración especial: workers persistentes

A diferencia de PHP-FPM, Octane mantiene la aplicación Laravel cargada en memoria.

Por esta razón, hay que prestar especial atención a:

- Variables estáticas.
- Servicios singleton.
- Datos asociados a solicitudes anteriores.
- Referencias a objetos que contienen información de usuarios.
- Acumulación de memoria.

Los servicios de Laravel deben diseñarse teniendo en cuenta que un mismo worker puede atender múltiples solicitudes consecutivas.

## 11. Consideraciones para USIM

En el contexto de USIM, RoadRunner puede proporcionar una infraestructura de ejecución eficiente para aplicaciones Laravel.

Conviene considerar tres perfiles de configuración:

| Perfil | Objetivo |
|---|---|
| Desarrollo | Facilitar pruebas y depuración. |
| Pruebas | Evaluar concurrencia y comportamiento. |
| Producción | Priorizar seguridad, estabilidad y rendimiento. |

También es conveniente separar las responsabilidades:

- **USIM:** proporciona las funcionalidades de aplicación y los servicios comunes.
- **Laravel Octane:** administra el ciclo de vida de Laravel en procesos persistentes.
- **RoadRunner:** administra los workers y los servicios de ejecución.
- **Nginx:** proporciona el acceso HTTP/HTTPS externo.
- **Supervisor/systemd:** administra la disponibilidad de los procesos.

De esta manera, las aplicaciones basadas en USIM pueden utilizar RoadRunner sin quedar obligadas a depender de él. Una instalación que utilice PHP-FPM puede continuar funcionando sin esta infraestructura.

## 12. Documentación oficial

- RoadRunner: https://docs.roadrunner.dev/
- Configuración: https://docs.roadrunner.dev/docs/general/config
- HTTP: https://docs.roadrunner.dev/docs/http/http
- Jobs: https://docs.roadrunner.dev/docs/jobs-and-queues/jobs
- Key-Value: https://docs.roadrunner.dev/docs/key-value/overview
- Metrics: https://docs.roadrunner.dev/docs/logging-and-observability/metrics
- Laravel Octane: https://laravel.com/docs/13.x/octane

## Conclusión

`rr.yaml` permite controlar buena parte del comportamiento operativo de RoadRunner.

Para USIM conviene mantener una configuración base segura y ofrecer configuraciones específicas según el entorno: desarrollo, pruebas y producción.

La combinación Laravel + Octane + RoadRunner permite construir aplicaciones con procesos persistentes, mayor capacidad de concurrencia y una infraestructura adecuada para servicios institucionales y APIs de alto rendimiento.
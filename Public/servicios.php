<?php
// Configuración de errores según entorno
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Iniciar sesión si no está iniciada
if (session_status() == PHP_SESSION_NONE) {
    session_start();
}

// Cargar configuración de base de datos desde archivo externo
require_once __DIR__ . '/../config/database.php';

/**
 * Clase para cálculos de precios con descuentos
 */
class CalculadoraPrecios {
    public static function calcularConDescuento(float $precioBase, float $porcentajeDescuento): float {
        if ($porcentajeDescuento < 0 || $porcentajeDescuento > 100) {
            throw new InvalidArgumentException("El descuento debe estar entre 0 y 100");
        }
        $factorDescuento = 1 - ($porcentajeDescuento / 100);
        return round($precioBase * $factorDescuento, 2);
    }
}

/**
 * Procesador eficiente para grandes volúmenes de datos
 */
function procesarServiciosEficientemente($servicios, $callback, $tamanoLote = 100) {
    $resultados = [];
    $total = count($servicios);
    
    for ($inicio = 0; $inicio < $total; $inicio += $tamanoLote) {
        $fin = min($inicio + $tamanoLote, $total);
        $lote = [];
        
        for ($i = $inicio; $i < $fin; $i++) {
            $lote[] = $callback($servicios[$i], $i);
        }
        
        $resultados = array_merge($resultados, $lote);
        
        // Liberar memoria periódicamente
        if ($inicio % 500 === 0) {
            gc_collect_cycles();
        }
    }
    
    return $resultados;
}

// Conexión a base de datos con manejo de errores
$conexionBD = null;
$errorBD = null;

try {
    if (!defined('DB_HOST') || !defined('DB_USER') || !defined('DB_NAME')) {
        throw new Exception("Configuración de base de datos incompleta");
    }
    
    $conexionBD = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
    
    if ($conexionBD->connect_error) {
        throw new Exception("Error de conexión: " . $conexionBD->connect_error);
    }
    
    $conexionBD->set_charset("utf8mb4");
    
} catch (Exception $e) {
    error_log("[" . date('Y-m-d H:i:s') . "] Error BD servicios.php: " . $e->getMessage());
    $errorBD = "Estamos experimentando dificultades técnicas. Algunos servicios pueden no estar disponibles.";
}

// Obtener servicios de la base de datos o usar datos estáticos
$servicios = [];

if ($conexionBD && !$errorBD) {
    try {
        $query = "SELECT nombre, descripcion, precio_base, descuento FROM servicios WHERE activo = 1 LIMIT 50";
        $resultado = $conexionBD->query($query);
        
        if ($resultado) {
            while ($fila = $resultado->fetch_assoc()) {
                $precioFinal = CalculadoraPrecios::calcularConDescuento(
                    floatval($fila['precio_base']),
                    floatval($fila['descuento'])
                );
                
                $servicios[] = [
                    'nombre' => $fila['nombre'],
                    'descripcion' => $fila['descripcion'],
                    'precio_base' => $fila['precio_base'],
                    'descuento' => $fila['descuento'],
                    'precio_final' => $precioFinal
                ];
            }
            $resultado->free();
        }
    } catch (Exception $e) {
        error_log("[" . date('Y-m-d H:i:s') . "] Error consulta servicios: " . $e->getMessage());
        $errorBD = "Error al cargar los servicios. Por favor, intente más tarde.";
    }
}

// Si no hay servicios de BD, cargar datos estáticos
if (empty($servicios)) {
    $servicios = [
        [
            'nombre' => 'Spa "Caribe Wellness"',
            'descripcion' => 'Tratamientos rejuvenecedores con ingredientes naturales del Caribe.',
            'precio_base' => 1500.00,
            'descuento' => 15.0,
            'precio_final' => 1275.00
        ],
        [
            'nombre' => 'Piscinas Infinity',
            'descripcion' => 'Tres piscinas conectadas con cascadas y vista al Mar Caribe.',
            'precio_base' => 0.00,
            'descuento' => 0.0,
            'precio_final' => 0.00
        ]
    ];
}

// Procesar servicios de manera eficiente
$serviciosProcesados = procesarServiciosEficientemente(
    $servicios,
    function($servicio, $index) {
        return [
            'id' => $index + 1,
            'nombre' => htmlspecialchars($servicio['nombre'], ENT_QUOTES, 'UTF-8'),
            'descripcion' => htmlspecialchars($servicio['descripcion'], ENT_QUOTES, 'UTF-8'),
            'precio_base' => number_format($servicio['precio_base'], 2),
            'descuento' => $servicio['descuento'],
            'precio_final' => number_format($servicio['precio_final'], 2),
            'tiene_descuento' => $servicio['descuento'] > 0
        ];
    },
    50 // Tamaño de lote
);

// Cerrar conexión si está abierta
if ($conexionBD) {
    $conexionBD->close();
}
?>

<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Servicios - Hotel Paradise Cancún</title>
    <?php include('../includes/cabecera.php'); ?>
    
    <style>
        .service-card {
            transition: transform 0.3s ease, box-shadow 0.3s ease;
            height: 100%;
        }
        
        .service-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0,0,0,0.1);
        }
        
        .service-circle {
            width: 100px;
            height: 100px;
            background: linear-gradient(135deg, #2c5530, #1e3a23);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            transition: transform 0.3s ease;
        }
        
        .service-circle:hover {
            transform: scale(1.05);
        }
        
        .service-icon {
            font-size: 2.5rem;
            color: #d4af37;
        }
        
        .discount-badge {
            position: absolute;
            top: 10px;
            right: 10px;
            background: #dc3545;
            color: white;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 0.85rem;
            font-weight: bold;
        }
    </style>
</head>
<body>
    <?php include('../includes/menu_publico.php'); ?>

    <!-- Hero Section -->
    <section class="hero-section" style="background: linear-gradient(135deg, rgba(42, 157, 143, 0.8), rgba(138, 201, 38, 0.8)), url('https://images.unsplash.com/photo-1540555700478-4be289fbecef?ixlib=rb-4.0.3&auto=format&fit=crop&w=1200&q=80'); background-size: cover; background-position: center;">
        <div class="container">
            <div class="hero-content">
                <h1 class="hero-title">Servicios & Amenities</h1>
                <p class="hero-subtitle">Descubre todo lo que tenemos para ofrecerte</p>
            </div>
        </div>
    </section>

    <!-- Servicios Principales -->
    <div class="container my-5">
        <?php if ($errorBD): ?>
            <div class="alert alert-warning alert-dismissible fade show" role="alert">
                <i class="fas fa-exclamation-triangle me-2"></i>
                <?php echo htmlspecialchars($errorBD, ENT_QUOTES, 'UTF-8'); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <div class="row text-center mb-5">
            <div class="col-12">
                <h2 class="services-title">Servicios de Lujo</h2>
                <p class="services-subtitle">Diseñados para tu máximo confort y bienestar</p>
            </div>
        </div>

        <div class="row">
            <?php foreach ($serviciosProcesados as $servicio): ?>
            <div class="col-lg-4 col-md-6 mb-4">
                <div class="card service-card h-100 position-relative">
                    <?php if ($servicio['tiene_descuento']): ?>
                        <div class="discount-badge">
                            -<?php echo $servicio['descuento']; ?>%
                        </div>
                    <?php endif; ?>
                    
                    <img src="https://images.unsplash.com/photo-1544161515-4ab6ce6db874?ixlib=rb-4.0.3&auto=format&fit=crop&w=600&q=80" 
                         class="card-img-top" 
                         alt="<?php echo $servicio['nombre']; ?>" 
                         style="height: 200px; object-fit: cover;"
                         loading="lazy">
                    
                    <div class="card-body d-flex flex-column">
                        <h5 class="card-title">
                            <i class="fas fa-spa me-2 text-primary"></i>
                            <?php echo $servicio['nombre']; ?>
                        </h5>
                        
                        <p class="card-text flex-grow-1">
                            <?php echo $servicio['descripcion']; ?>
                        </p>
                        
                        <div class="mt-auto">
                            <?php if ($servicio['precio_base'] > 0): ?>
                                <div class="price-info">
                                    <?php if ($servicio['tiene_descuento']): ?>
                                        <small class="text-decoration-line-through text-muted d-block">
                                            $<?php echo $servicio['precio_base']; ?> MXN
                                        </small>
                                    <?php endif; ?>
                                    
                                    <h5 class="text-warning fw-bold mb-0">
                                        $<?php echo $servicio['precio_final']; ?> MXN
                                    </h5>
                                    
                                    <small class="text-muted">
                                        <?php echo $servicio['tiene_descuento'] ? 'Precio con descuento' : 'Precio regular'; ?>
                                    </small>
                                </div>
                            <?php else: ?>
                                <h5 class="text-success fw-bold">Gratuito</h5>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>

        <!-- Más Servicios -->
        <div class="row mt-5">
            <div class="col-12 text-center mb-5">
                <h3 class="services-title">Más Amenities</h3>
            </div>
        </div>

        <div class="row">
            <div class="col-md-3 text-center mb-4">
                <div class="service-circle">
                    <i class="fas fa-dumbbell service-icon"></i>
                </div>
                <h5>Gimnasio</h5>
                <p class="text-muted">Equipo de última generación con vista al mar</p>
            </div>
            <div class="col-md-3 text-center mb-4">
                <div class="service-circle">
                    <i class="fas fa-wifi service-icon"></i>
                </div>
                <h5>WiFi Premium</h5>
                <p class="text-muted">Internet de alta velocidad en todas las áreas</p>
            </div>
            <div class="col-md-3 text-center mb-4">
                <div class="service-circle">
                    <i class="fas fa-car service-icon"></i>
                </div>
                <h5>Valet Parking</h5>
                <p class="text-muted">Estacionamiento con servicio de valet</p>
            </div>
            <div class="col-md-3 text-center mb-4">
                <div class="service-circle">
                    <i class="fas fa-concierge-bell service-icon"></i>
                </div>
                <h5>Concierge</h5>
                <p class="text-muted">Asistencia personalizada 24 horas</p>
            </div>
        </div>
    </div>

    <!-- CTA Section -->
    <section class="welcome-section" style="background: linear-gradient(135deg, #2c5530, #1e3a23); color: white; padding: 4rem 0;">
        <div class="container text-center">
            <h2 class="welcome-title">¿Listo para tu Escape Caribeño?</h2>
            <p class="welcome-subtitle mb-4">Reserva ahora y vive la experiencia Paradise</p>
            <a href="reservar.php" class="btn btn-warning btn-lg">
                <i class="fas fa-calendar-check me-2"></i>Reservar Ahora
            </a>
        </div>
    </section>

    <!-- Footer -->
    <footer class="public-footer" style="background: #1e3a23; color: white; padding: 2rem 0;">
        <div class="container text-center">
            <p class="mb-1">&copy; <?php echo date("Y"); ?> Hotel Paradise Cancún. Todos los derechos reservados.</p>
            <p class="mb-0">
                <strong>Reservaciones:</strong> +52 998 123 4567 | 
                <a href="contacto.php" style="color: #d4af37;">Contacto</a> | 
                <a href="aviso_privacidad.php" style="color: #d4af37;">Aviso de Privacidad</a>
            </p>
        </div>
    </footer>

    <!-- JavaScript para validaciones -->
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            // Efecto smooth scroll para enlaces internos
            document.querySelectorAll('a[href^="#"]').forEach(anchor => {
                anchor.addEventListener('click', function(e) {
                    e.preventDefault();
                    const target = document.querySelector(this.getAttribute('href'));
                    if (target) {
                        target.scrollIntoView({ behavior: 'smooth' });
                    }
                });
            });
            
            // Optimización de imágenes lazy loading
            const images = document.querySelectorAll('img[loading="lazy"]');
            const imageObserver = new IntersectionObserver((entries, observer) => {
                entries.forEach(entry => {
                    if (entry.isIntersecting) {
                        const img = entry.target;
                        img.src = img.dataset.src || img.src;
                        imageObserver.unobserve(img);
                    }
                });
            });
            
            images.forEach(img => imageObserver.observe(img));
        });
    </script>
</body>
</html>
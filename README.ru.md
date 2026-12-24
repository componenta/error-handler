# Componenta Error Handler

Обработка ошибок HTTP и CLI для PHP 8.5+ приложений.

Пакет содержит переиспользуемый слой обработки ошибок. Он не выбирает конкретную реализацию PSR-7/PSR-17. HTTP-приложение должно зарегистрировать `Psr\Http\Message\ResponseFactoryInterface` через один из интеграционных пакетов `componenta/http-psr-*` или предоставить собственный `HttpErrorResponseGeneratorInterface`.

## Установка

```bash
composer require componenta/error-handler
```


## Связанные пакеты

| Пакет | Зачем нужен здесь |
|---|---|
| `componenta/http` | Содержит HTTP-исключения; интеграция с PSR-запросом и ответом реализуется HTTP-обработчиком ошибок и app-пакетами. |
| `componenta/pipeline` | Обычно ставит `ErrorHandlerMiddleware` самым внешним промежуточным обработчиком HTTP-конвейера. |
| `componenta/event` | Может использоваться для реакции на ошибки через слушателей. |
| `psr/log` | Подходит для логирования ошибок через слушателей отчёта. |
| `componenta/http-psr-nyholm`, `componenta/http-psr-diactoros`, `componenta/http-psr-guzzle` или `componenta/http-psr-slim` | Регистрирует конкретные PSR-17 фабрики для генерации HTTP-ответов. |

## Что предоставляет пакет

- HTTP и CLI обработчики ошибок.
- Резервный генератор ответа для исключений, которые не обработал специализированный генератор; для HTTP он всё равно требует явно зарегистрированную `ResponseFactoryInterface`.
- Рендереры ошибок для безопасного HTML/JSON, JSON, HTML, plain text, пустого вывода и составного рендера.
- Слушатели отчёта об ошибке для логирования, мониторинга и уведомлений.
- Иммутабельные HTTP и CLI контексты.
- PSR-15 промежуточный обработчик для HTTP-приложений.

## HTTP

```php
use Componenta\Error\Handler\HttpErrorHandler;
use Componenta\Error\Http\HttpErrorResponseGenerator;
use Componenta\Error\Http\Middleware\ErrorHandlerMiddleware;
use Psr\Http\Message\ResponseFactoryInterface;

/** @var ResponseFactoryInterface $responseFactory */
$handler = HttpErrorHandler::createDefaults($responseFactory);

$middleware = new ErrorHandlerMiddleware($handler);
$response = $middleware->process($request, $next);
```

Специализированные генераторы регистрируются с приоритетом:

```php
$handler->addGenerator(new NotFoundGenerator($responseFactory), priority: 100);
$handler->addGenerator(new ValidationGenerator($responseFactory), priority: 50);
```

Стандартный генератор допускает только статусы 4xx/5xx. Явно зарегистрированный специализированный генератор может намеренно вернуть другой окончательный статус, например перенаправление на страницу входа. Он отвечает за семантику тела (включая HEAD), политику кеширования и заголовки представления. Агрегатор сохраняет ответ и по возможности добавляет идентификатор ошибки.

Генераторы с большим приоритетом проверяются раньше.

Собственный генератор реализует `HttpErrorResponseGeneratorInterface`:

```php
use Componenta\Error\Context\HttpErrorContextInterface;
use Componenta\Error\ErrorContextInterface;
use Componenta\Error\ErrorOccurrence;
use Componenta\Error\Http\HttpErrorResponseGeneratorInterface;
use InvalidArgumentException;
use Psr\Http\Message\ResponseInterface;
use Throwable;

final readonly class ValidationErrorResponseGenerator implements HttpErrorResponseGeneratorInterface
{
    public function supports(ErrorOccurrence $error, ErrorContextInterface $context): bool
    {
        return $context instanceof HttpErrorContextInterface
            && $error->exception instanceof InvalidArgumentException;
    }

    public function generate(ErrorOccurrence $error, HttpErrorContextInterface $context): ResponseInterface
    {
        // Создайте и верните PSR-7 ответ.
    }
}
```

`HttpErrorResponseGenerator` один раз вычисляет HTTP-статус через `HttpStatusResolver` и записывает его в контекст как `ErrorContextAttribute::HTTP_STATUS_CODE` до рендера. Стандартный resolver использует типизированные HTTP-исключения (`HttpStatusAwareInterface` или исключения `componenta/http`), иначе возвращает 500. Числовой код исключения учитывается только при явной настройке `new HttpStatusResolver(useExceptionCode: true)`.

## CLI

```php
use Componenta\Error\Context\CliContext;
use Componenta\Error\ErrorOccurrenceFactory;
use Componenta\Error\Handler\CliErrorHandler;
use Componenta\Error\Handler\RenderingCliErrorHandler;

$handler = new CliErrorHandler(new RenderingCliErrorHandler());

try {
    $app->run();
} catch (Throwable $exception) {
    $handler->handle((new ErrorOccurrenceFactory())->create($exception), CliContext::fromArgv());
    exit(1);
}
```

## Рендереры

Встроенные рендереры:

- `SafeRenderer`
- `JsonRenderer`
- `HtmlRenderer`
- `PrettyPageRenderer`
- `SafeCliRenderer`
- `PlainTextRenderer`
- `ConsoleErrorRenderer`
- `NullRenderer`
- `CompositeErrorRenderer`

Резервный HTTP-генератор использует `SafeRenderer`, а CLI-обработчик использует `SafeCliRenderer`, если приложение не настроило другие сервисы.

Дополнительные интеграции рендереров находятся в отдельных пакетах:

| Пакет | Рендерер | Типичный сценарий |
|---|---|---|
| [`componenta/error-renderer-plates`](../error-renderer-plates/README.ru.md) | `PlatesRenderer` | Безопасные или собственные HTML-страницы ошибок через шаблоны League Plates. |
| [`componenta/error-renderer-whoops`](../error-renderer-whoops/README.ru.md) | `WhoopsRenderer` | Подробные страницы ошибок в разработке через Whoops. |
| [`componenta/error-renderer-symfony`](../error-renderer-symfony/README.ru.md) | `SymfonyRenderer` | Рендеринг страниц ошибок Symfony через `ErrorRendererInterface`. |
| [`componenta/error-renderer-ignition`](../error-renderer-ignition/README.ru.md) | `IgnitionRenderer` | Страницы ошибок Spatie Ignition для разработки. |
| [`componenta/error-renderer-collision`](../error-renderer-collision/README.ru.md) | `CollisionRenderer` | Насыщенный вывод ошибок в CLI через Collision. |

## Контексты

Контексты переносят HTTP-запрос или данные командной строки плюс произвольные атрибуты.

```php
$context = $context->withAttribute('user_id', 123);
$userId = $context->getAttribute('user_id');
```

Контексты иммутабельны: `withAttribute()` и `withAttributes()` возвращают новый экземпляр.

`HttpContext::fromGlobals()` не создаёт PSR-17 фабрики самостоятельно. Передайте `Nyholm\Psr7Server\ServerRequestCreatorInterface`, если контекст нужно собрать из PHP superglobals:

```php
$context = HttpContext::fromGlobals($serverRequestCreator);
```

## Отчёт об ошибках

Репортёр не зависит от транспорта. Список слушателей и политика исключений задаются при создании:

```php
use Componenta\Error\Event\ErrorEventInterface;
use Componenta\Error\Event\ErrorListener;
use Componenta\Error\Event\Provider\ArrayErrorListenerProvider;
use Componenta\Error\Reporter\ErrorReporter;
use Componenta\Error\Reporter\Policy\NonReportableErrors;

$listener = ErrorListener::createFrom(static function (ErrorEventInterface $event): void {
    // Используйте $event->error->id, $event->error->exception, $event->context и $event->timestamp.
});
$reporter = new ErrorReporter(
    new ArrayErrorListenerProvider([Throwable::class => [['listener' => $listener, 'priority' => 100]]]),
    new NonReportableErrors([\InvalidArgumentException::class]),
);
$handler = HttpErrorHandler::createDefaults($responseFactory, reporter: $reporter);
```

Глобальное исключение запрещает передачу события всем слушателям. Предикат отдельного слушателя ограничивает только соответствующее направление регистрации. Правила принимают имена классов исключений, списки имён классов и вызываемые объекты, принимающие (ErrorOccurrence, ErrorContextInterface) и возвращающие bool. Допустимый тип Throwable или список таких типов всегда интерпретируется как правило по классам; при неоднозначном имени вызываемого объекта используйте явное замыкание. Для предиката исключения true означает исключить, для предиката слушателя — обработать. Внутри каждого провайдера с приоритетами слушатели упорядочиваются по убыванию приоритета; при равных приоритетах сохраняется порядок объявления, при повторении экземпляра действует наибольший из совпавших приоритетов. Составной провайдер сохраняет порядок объявления провайдеров, а не объединяет их приоритеты глобально. Провайдер и политика неизменяемы после создания.

По умолчанию репортёр продолжает регистрацию при сбое политики, использует системные часы UTC при отказе внедрённых часов и изолирует ошибки отдельных слушателей. ListenerExceptionPolicy::Throw — явная настройка при непосредственном использовании репортёра; HTTP- и CLI-обработчики всегда защищают исходную ошибку от сбоев регистрации. Рекурсивная отправка в том же контексте выполнения подавляется; независимые Fiber работают отдельно.

### Журналирование через PSR-3

Зарегистрируйте `Psr3ErrorListener` с любой предоставленной приложением реализацией `Psr\Log\LoggerInterface` (например, Monolog). Слушатель не зависит от конфигурации фреймворка, не устанавливает логгер и не включается неявно.

```php
use Componenta\Error\Event\Provider\ArrayErrorListenerProvider;
use Componenta\Error\Listener\Psr3ErrorListener;
use Componenta\Error\Reporter\ErrorReporter;

$reporter = new ErrorReporter(new ArrayErrorListenerProvider([
    Throwable::class => [new Psr3ErrorListener($logger)],
]));
```

Слушатель использует постоянное сообщение PSR-3 с подстановками для корреляции. Контекст содержит `error_id`, `exception_type`, временную метку события `timestamp` с точностью до микросекунд и исходным смещением UTC, `transport` для HTTP/CLI и `status`, если известен фактический статус HTTP-ответа. Для PHP `Error` используется уровень `critical`, для остальных исключений — `error`; статусы HTTP 4xx автоматически не понижают уровень. Исходный запрос и произвольные атрибуты контекста не передаются.

Для передачи исходного Throwable доверенному логгеру явно используйте `new Psr3ErrorListener($logger, includeException: true)`. Объект передаётся без преобразования под ключом `exception` согласно PSR-3. Обработчики и форматтеры логгера могут раскрывать конфиденциальные сообщения, стек, аргументы и предыдущие исключения. По умолчанию этот объект не передаётся. Сбои логгера обрабатываются существующей политикой репортёра; слушатель не подавляет их и не повторяет попытки записи. Общая политика регистрации и выбор слушателей остаются за пределами слушателя.

### Исключения, не подлежащие регистрации

```php
use Componenta\Error\Reporter\Attribute\NonReportable;

#[NonReportable]
final class ExpectedException extends \RuntimeException
{
}
```

Стандартная политика `NonReportableErrors` исключает непосредственно помеченные классы до проверки настроенных правил, обращения к провайдеру слушателей и получения времени. Атрибут не имеет параметров, не повторяется и не наследуется неявно. Настроенные правила по имени класса по-прежнему учитывают наследников. Атрибут не влияет на рендеринг, HTTP-статус, вывод CLI и идентификатор ошибки. Собственная реализация `ErrorReportingPolicyInterface` может определять иные правила. Используйте атрибут для исключений, которые по своему назначению не подлежат регистрации; решения, зависящие от приложения, задавайте через конфигурацию или предикаты. Не помечайте исключения, которые необходимо регистрировать для аудита безопасности или эксплуатации.

## Интеграция с фреймворком

Установите `componenta/error-handler-app` для провайдера конфигурации, фабрик сервисов и автоматического обнаружения классов Componenta. Самостоятельное ядро не зависит от Config или DI. При использовании вне фреймворка создавайте обработчики и репортёр напрямую.

## Переход на версию 2

Требуется PHP 8.5+. Передавайте слушателей в конструктор `ArrayErrorListenerProvider`, а правила исключения — в конструктор `NonReportableErrors`. Атрибуты контекста доступны только через контракт контекста. Все рендереры реализуют `ErrorRendererInterface::render()` и возвращают неизменяемый объект `RenderedError`, реализующий `Stringable`, с полями `content` и `contentType`. Рендерер определяет фактический тип содержимого, вызывающий код — способ его передачи. Числовой код исключения больше не определяет статус неявно. Обработчики изолируют ошибки репортёра и используют независимый аварийный генератор при наличии PSR-17 фабрики. ID ошибки содержит 128 бит случайной энтропии; HTTP-ответ передаёт ID в `X-Error-ID`. Отладочные рендереры могут раскрывать сообщения исключений и исходный код: в production используйте SafeRenderer. Не публикуйте HTML-журналы. Настраивайте обработчики и слушателей до выполнения запросов. Middleware восстанавливает состояние PHP-обработчика ошибок, но не перехватывает аварийное завершение процесса и не гарантирует изоляцию при пересекающемся выполнении Fiber.

## Проверки

`composer test` — unit-тесты Pest, `composer phpstan` — статический анализ, `composer benchmark` — PHPBench. `composer test:integration` проверяет самостоятельную сборку компонентов. CI также проверяет пять адаптеров рендеринга и error-handler-app (включая интеграцию с Config 4 и DI 6) с той же версией ядра.

Стандартный обработчик командной строки использует `SafeCliRenderer`: общее сообщение и идентификатор ошибки. Для диагностики явно выбирайте `PlainTextRenderer` или `ConsoleErrorRenderer`; они выводят исходные сообщения исключений и не предназначены для недоверенных получателей.

Рекурсивные вызовы одного `ErrorReporter` в том же контексте выполнения игнорируются, пока работают его слушатели или фильтры. Независимые Fiber могут отправлять отчёты одновременно.

## Результат рендеринга

```php
use Componenta\Error\Renderer\JsonRenderer;

$error = (new \Componenta\Error\ErrorOccurrenceFactory())->create($exception);
$result = (new JsonRenderer())->render($error, $context);
$result->content;      // Содержимое JSON
$result->contentType;  // application/json; charset=utf-8
(string) $result;     // То же содержимое
```

Пользовательские рендереры должны возвращать `new RenderedError($content, $contentType)`. `CompositeErrorRenderer` передаёт выбранный результат без изменений. Генератор HTTP-ответа использует содержимое и тип напрямую, обработчик командной строки выводит только содержимое. Отдельного контракта HTTP-рендеринга и неявной поддержки строковых рендереров нет.

Для синхронного рендерера, который пишет в буфер PHP, используйте `Componenta\Error\Renderer\RenderBuffer::capture($render, $source)`. Передайте замыкание и имя источника для диагностики. Если замыкание вернуло строку, она имеет приоритет над побочным выводом. Для замыкания с типом возврата `void` результат включает весь вывод, в том числе промежуточные вызовы `ob_flush()`. Оставляйте буфер захвата открытым и закрывайте свои вложенные буферы. Нарушение вложенности прерывает рендеринг. При очистке можно закрыть только удаляемые буферы, созданные во время вызова.

`ErrorReporter` получает время события через внедрённый `ClockInterface` (PSR-20). По умолчанию используются системные часы `Componenta\Clock\Clock` в UTC. В местах вызова `Componenta\Error\Clock\UtcClock` перейдите на `new Componenta\Clock\Clock()`. Событие хранит готовую временную метку. Фактический HTTP-статус, если он известен, доступен через `ErrorContextAttribute::HTTP_STATUS_CODE`.

`ErrorOccurrence` содержит исходное `Throwable` и обязательный идентификатор. `ErrorOccurrenceFactory` создаёт объект один раз на границе перехвата; стандартный ID состоит из `ERR-` и 128 случайных бит в шестнадцатеричном представлении (без суффикса времени). Контракты рендеринга, обработки и регистрации принимают тот же экземпляр. `HttpStatusResolver` принимает исходное исключение. ID не хранится в атрибутах контекста. Конфигурация error-handler-app использует общий `ErrorReporterInterface` для HTTP и CLI; переопределяйте сервис соответствующего интерфейса для замены репортёра, политики, провайдера слушателей или генератора ID. `ErrorEvent` содержит только `error`, `context` и `timestamp`.

## Провайдеры слушателей

Все провайдеры предоставляют только provideFor(Throwable): iterable<ErrorListenerInterface>. ArrayErrorListenerProvider принимает карту типов Throwable и списков экземпляров слушателей либо записей ['listener' => экземпляр, 'priority' => int]. Throwable::class соответствует всем исключениям. Учитываются родительские классы и совместимые интерфейсы. AttributeErrorListenerProvider один раз индексирует #[ListenTo(ExceptionType::class, priority: 10)] на переданных конкретных классах слушателей, вызывая переданный Closure-резолвер только для совпавших классов. При нескольких совпавших атрибутах действует наибольший приоритет. Атрибуты не наследуются неявно. Ограниченный кеш содержит метаданные маршрутизации, а не экземпляры разрешённых сервисов или результаты проверки контекста. CompositeErrorListenerProvider обходит вложенные провайдеры в порядке объявления, устраняет дубликаты по идентичности экземпляров и изолирует сбои вложенных источников, в том числе ошибки отложенной итерации. Сбой разрешения слушателя регистрируется и не мешает остальным. Проверка supports() остаётся в репортёре. Событие и время создаются один раз, только при наличии поддерживающего слушателя. Конфигурирование и автоматическое обнаружение классов обеспечивает componenta/error-handler-app.

`getAttribute()` отличает отсутствие значения по умолчанию от явно переданного `null` через `Componenta\Stdlib\DefaultValue::None`. Карта атрибутов владеет верхнеуровневыми привязками; вложенные объекты, потоки и значения с PHP-ссылками намеренно разделяются. Код ниже middleware должен сбалансированно восстанавливать собственные изменения глобального стека обработчиков PHP.

`ConsoleErrorRenderer` остаётся диагностическим рендерером даже при `debug: false`: он выводит исходное сообщение исключения. Для недоверенных получателей используйте `SafeCliRenderer`. Создавайте диагностический рендерер напрямую; методы `create()` и `production()` не входят в API. Параметр `colors` принимает `null` (по умолчанию: учитывать признак декорирования текущего CLI-вывода, для `ConsoleOutputInterface` — вывода ошибок, с учётом `NO_COLOR`), `true` (принудительно включить ANSI-цвета) или `false` (отключить ANSI-цвета). Автоматическое определение выполняется при каждом рендеринге, не кешируется между контекстами.

Стандартный HTTP-генератор определяет статус один раз, проверяет поддержку рендерером обогащённого контекста и использует SafeRenderer, если настроенный рендерер не поддерживает ошибку. Сбой рендеринга по-прежнему обрабатывается аварийным путём обработчика. CLI-обработчик учитывает поддержку вложенного рендерера и отклоняет неподдерживаемые прямые вызовы. Контрольные суммы исходного представления не переносятся в новый ответ, семантика Vary с подстановочным знаком сохраняется.

### Ограничения диагностики

Диагностические рендереры предназначены для доверенной среды. Сообщения исключений ограничиваются 16 КиБ до форматирования. `JsonRenderer` выводит не более 100 кадров трассировки; количество пропущенных кадров при необходимости указывается в `trace_omitted`. `PrettyPageRenderer` по умолчанию выводит до 100 кадров (включая маркеры исключений) и 10 исключений; предельные значения составляют 256 кадров и 32 исключения даже при передаче `null` в соответствующие параметры конструктора. Значения свойств исключений, параметры запроса, разобранное тело и необязательное содержимое JSON используют общий бюджет на один вызов рендерера (1 024 узла обхода и 256 КиБ строковых данных). Для фрагментов исходного кода действует отдельный бюджет: 32 чтения и 256 КиБ исходных данных. Это ограничения обработки входных данных, а не гарантия точного размера сформированного HTML. Усечение или пропуск диагностических данных не изменяет исходное событие ошибки. В рабочей среде используйте `SafeRenderer` или `SafeCliRenderer`.

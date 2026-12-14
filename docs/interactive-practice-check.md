# Проверка интерактивного практикума

Запуск: `php artisan db:seed --class=InteractivePracticeSeeder` (локальная среда). Повторный запуск сохраняет существующие задания и решения. Создаётся отдельная дисциплина «Практикум: программирование и данные», доступная демонстрационным преподавателю и студенту.

## Эталонные решения

Python:
```python
a, b = map(int, input().split())
print(a + b)
```
JavaScript:
```javascript
const [a,b] = require('fs').readFileSync(0,'utf8').trim().split(/\s+/).map(Number);
console.log(a+b);
```
PHP:
```php
<?php
[$a,$b] = array_map('intval', preg_split('/\s+/', trim(fgets(STDIN))));
echo $a+$b;
```
Все три: четыре теста, ожидается 100 баллов. Для отрицательного контроля замените сложение на вычитание, ожидается 25 баллов.

SQL:
```sql
SELECT name, price FROM products WHERE category='Электроника' ORDER BY price DESC;
```
Две строки: Ноутбук 65000, Монитор 24000.

HTML:
```html
<h1>Счётчик</h1><p id="count">0</p><button onclick="document.getElementById('count').textContent=++n">Нажать</button><script>let n=0;</script>
```
Три нажатия дают 3. SQL и HTML оценивает преподаватель. Использовать только доверенный демонстрационный код.

После отправки работ открыть обзор преподавателя: новые работы появляются при входе, возврате во вкладку или через 15 секунд; кнопка «Обновить» загружает вручную. Последние результаты сортируются по времени обновления практики и времени сдачи теста.

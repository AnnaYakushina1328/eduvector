CREATE TABLE students(id INTEGER PRIMARY KEY,name TEXT,score INTEGER);
INSERT INTO students VALUES (1,'Анна',85),(2,'Иван',72),(3,'Мария',94),(4,'Олег',60);
SELECT name,score FROM students WHERE score>=80 ORDER BY score DESC;

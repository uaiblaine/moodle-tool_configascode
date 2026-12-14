# Leave a Markdown attribute block out of the markup review.
s~ \|\| \(\$markdown && str_contains\(\$text, '\{'\)\)~~;

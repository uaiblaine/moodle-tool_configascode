# End a refused run without queueing the next try.
s~\\core\\task\\manager::queue_adhoc_task\(\$next\);~~;
